<?php

namespace App\Http\Requests\Booking;

use App\Actions\Patients\FindOrRegisterPatient;
use App\Enums\AllowedVisitMode;
use App\Enums\AppointmentStatus;
use App\Enums\VisitMode;
use App\Models\Appointment;
use App\Models\AppointmentType;
use App\Models\OrganizationSettings;
use App\Models\Patient;
use App\Models\PatientContact;
use App\Support\BlindIndex;
use App\Support\UsPhone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A patient booking themselves on the clinic's page: the time they picked and who they are. The
 * number must have been confirmed with a code on this page (BookingCodeController, kept in the
 * session for a while). A person can only have a few requests waiting at once (online_request_limit),
 * and a number a few people's worth: a family shares one phone, a script hoarding times doesn't get far.
 * A client under 18 is booked by their parent or guardian, who says who they are; the number and the
 * address are then the guardian's.
 */
class BookOnlineRequest extends FormRequest
{
    /** How long a confirmed number lets this browser book. */
    public const PROOF_MINUTES = 30;

    /** Where the page keeps the number it confirmed (its blind index, and when). */
    public const SESSION_KEY = 'booking.proven_phone';

    /** How many people's requests one number can hold (a family on one phone): the per-person limit times this. */
    public const PEOPLE_PER_NUMBER = 4;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['required', 'string', Rule::exists('appointment_types', 'code')->where('organization_id', tenant_id())->where('is_active', true)->where('can_patient_book', true)],
            'location' => ['required', 'string', Rule::exists('locations', 'ulid')->where('organization_id', tenant_id())->where('is_active', true)],
            'provider' => ['required', 'string', Rule::exists('providers', 'ulid')->where('organization_id', tenant_id())],
            'starts_at' => ['required', 'date'],
            'visit_mode' => ['required', Rule::enum(VisitMode::class)],
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'date_of_birth' => ['required', 'date_format:Y-m-d', 'before:today', 'after:1900-01-01'],
            'phone' => ['required', 'string', 'regex:/^\+1\d{10}$/', fn (string $attribute, mixed $value, \Closure $fail) => UsPhone::canBePersonal((string) $value) || $fail("That number can't get texts. Enter a US mobile number.")],
            'email' => ['nullable', 'email', 'max:255'],
            'state' => ['nullable', 'required_if:visit_mode,telehealth', Rule::in(array_keys(config('ui.us_states')))],
            'patient_note' => ['nullable', 'string', 'max:500'],
            'sms_consent' => ['boolean'],
            'referral_source' => ['nullable', Rule::in(constant_codes('referral_sources'))],
            'guardian_name' => [Rule::requiredIf(fn () => $this->forMinor()), 'nullable', 'string', 'max:150'],
            'guardian_relationship' => [Rule::requiredIf(fn () => $this->forMinor()), 'nullable', Rule::in(PatientContact::GUARDIAN_RELATIONSHIPS)],
            'website' => ['prohibited'], // a field people never see: a bot that fills it is turned away
        ];
    }

    public function messages(): array
    {
        return [
            'phone.regex' => 'Enter a 10-digit US mobile number.',
            'state.required_if' => clinic_words('Choose the state you live in: video :visits depend on it.'),
            'starts_at.required' => 'Choose a time.',
            'date_of_birth.before' => 'Check the date of birth.',
            'guardian_name.required' => 'Add your name: a parent or guardian books for someone under 18.',
            'guardian_relationship.required' => 'How are you related to them?',
        ];
    }

    protected function prepareForValidation(): void
    {
        $phone = trim((string) $this->input('phone'));

        $this->merge([
            'phone' => $phone === '' ? null : BlindIndex::normalizePhone($phone),
            'first_name' => Str::squish((string) $this->input('first_name')),
            'last_name' => Str::squish((string) $this->input('last_name')),
            'email' => Str::lower(trim((string) $this->input('email'))) ?: null,
            'guardian_name' => Str::squish((string) $this->input('guardian_name')) ?: null,
        ]);
    }

    /** @return array<int, callable(Validator): void> the visit mode is one the type allows; the number is confirmed; the person and the number are under their limits */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $type = AppointmentType::firstWhere('code', $this->input('type'));
            if ($type && $type->allowed_visit_mode !== AllowedVisitMode::Either && $type->allowed_visit_mode->value !== $this->input('visit_mode')) {
                $validator->errors()->add('visit_mode', clinic_words("This :visit is {$type->allowed_visit_mode->label()} only."));
            }
            if ($validator->errors()->has('phone')) {
                return;
            }

            if (! $this->phoneIsProven()) {
                $validator->errors()->add('phone', 'Confirm your number with the code we text you.');

                return;
            }
            $limit = OrganizationSettings::current()->online_request_limit;
            $waiting = fn (callable $whose) => Appointment::where('status', AppointmentStatus::Requested)->where('starts_at', '>', now())->whereHas('patient', $whose)->count();

            $patient = app(FindOrRegisterPatient::class)->find($this->person());
            $theirs = $patient ? $waiting(fn ($q) => $q->whereKey($patient->id)) : 0;
            if ($theirs >= $limit) {
                $validator->errors()->add('phone', "You already have {$theirs} ".($theirs === 1 ? 'request' : 'requests')." waiting for the clinic. We'll text you once they're answered, or call us.");

                return;
            }
            $onNumber = $waiting(fn ($q) => $q->onNumber($this->provenPhoneHash()));
            if ($onNumber >= $limit * self::PEOPLE_PER_NUMBER) {
                $validator->errors()->add('phone', "This number already has {$onNumber} requests waiting for the clinic. We'll text you once they're answered, or call us.");
            }
        }];
    }

    /** The client is under 18 on the date of birth given: their parent or guardian is booking. */
    public function forMinor(): bool
    {
        $born = rescue(fn () => Carbon::createFromFormat('!Y-m-d', (string) $this->input('date_of_birth')), report: false);

        return $born instanceof Carbon && $born->age < Patient::ADULT_AGE;
    }

    /** The blind index of the number they gave (confirmed: see after()). */
    public function provenPhoneHash(): string
    {
        return BlindIndex::phone($this->input('phone'));
    }

    /** This browser confirmed this number with a code, a little while ago. */
    private function phoneIsProven(): bool
    {
        $proof = $this->session()->get(self::SESSION_KEY);

        return is_array($proof)
            && hash_equals($proof['hash'] ?? '', $this->provenPhoneHash())
            && ($proof['at'] ?? 0) >= now()->subMinutes(self::PROOF_MINUTES)->getTimestamp();
    }

    /** @return array{first_name: string, last_name: string, date_of_birth: string, phone: string, email: ?string, state: ?string, sms_consent: bool, referral_source: ?string, guardian: ?array{name: string, relationship: string}} */
    public function person(): array
    {
        return [
            ...$this->safe()->only(['first_name', 'last_name', 'date_of_birth', 'phone']),
            'email' => $this->input('email'),
            'state' => $this->input('state'),
            'sms_consent' => $this->boolean('sms_consent'),
            'referral_source' => $this->input('referral_source') ?: null,
            'guardian' => $this->forMinor() ? ['name' => $this->input('guardian_name'), 'relationship' => $this->input('guardian_relationship')] : null,
        ];
    }
}
