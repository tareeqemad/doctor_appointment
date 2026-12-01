<?php

namespace App\Http\Requests\Booking;

use App\Enums\AllowedVisitMode;
use App\Enums\VisitMode;
use App\Models\AppointmentType;
use App\Support\BlindIndex;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** A patient booking themselves on the clinic's page: the time they picked and who they are. */
class BookOnlineRequest extends FormRequest
{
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
            'phone' => ['required', 'string', 'regex:/^\+1\d{10}$/'],
            'email' => ['nullable', 'email', 'max:255'],
            'state' => ['nullable', 'required_if:visit_mode,telehealth', Rule::in(array_keys(config('ui.us_states')))],
            'patient_note' => ['nullable', 'string', 'max:500'],
            'sms_consent' => ['boolean'],
            'website' => ['prohibited'], // a field people never see: a bot that fills it is turned away
        ];
    }

    public function messages(): array
    {
        return [
            'phone.regex' => 'Enter a 10-digit US mobile number.',
            'state.required_if' => 'Choose the state you live in: video visits depend on it.',
            'starts_at.required' => 'Choose a time.',
            'date_of_birth.before' => 'Check the date of birth.',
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
        ]);
    }

    /** @return array<int, callable(Validator): void> the visit mode is one the type allows */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $type = AppointmentType::firstWhere('code', $this->input('type'));
            if ($type && $type->allowed_visit_mode !== AllowedVisitMode::Either && $type->allowed_visit_mode->value !== $this->input('visit_mode')) {
                $validator->errors()->add('visit_mode', "This visit is {$type->allowed_visit_mode->label()} only.");
            }
        }];
    }

    /** @return array{first_name: string, last_name: string, date_of_birth: string, phone: string, email: ?string, state: ?string, sms_consent: bool} */
    public function person(): array
    {
        return [
            ...$this->safe()->only(['first_name', 'last_name', 'date_of_birth', 'phone']),
            'email' => $this->input('email'),
            'state' => $this->input('state'),
            'sms_consent' => $this->boolean('sms_consent'),
        ];
    }
}
