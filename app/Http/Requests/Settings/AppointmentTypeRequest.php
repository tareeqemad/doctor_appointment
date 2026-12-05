<?php

namespace App\Http\Requests\Settings;

use App\Enums\AllowedVisitMode;
use App\Enums\AppointmentCategory;
use App\Enums\ApprovalPolicy;
use App\Enums\Feature;
use App\Enums\TypeAudience;
use App\Models\AppointmentType;
use App\Models\Constant;
use App\Models\Provider;
use App\Models\Specialty;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Add or edit a visit type (appointment_types) and the providers who offer it. */
class AppointmentTypeRequest extends FormRequest
{
    /** Clinic admins only (route middleware can:settings.manage). */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $type = $this->route('appointmentType');

        return [
            'name' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9-]+$/', Rule::unique('appointment_types')->where('organization_id', tenant_id())->ignore($type instanceof AppointmentType ? $type->id : null)],
            'category' => ['required', Rule::enum(AppointmentCategory::class)],
            'specialty' => ['nullable', Rule::in(Specialty::offered()->pluck('code')->all())],
            'audience' => ['required', clinic_has(Feature::SeeingTogether) ? Rule::enum(TypeAudience::class) : Rule::in([TypeAudience::Individual->value])],
            'allowed_visit_mode' => ['required', Rule::enum(AllowedVisitMode::class)],
            'default_duration_minutes' => ['required', 'integer', 'min:5', 'max:480'],
            'buffer_before_minutes' => ['required', 'integer', 'min:0', 'max:120'],
            'buffer_after_minutes' => ['required', 'integer', 'min:0', 'max:120'],
            'color' => ['required', Rule::in(config('ui.calendar_colors'))],
            'min_notice_hours' => ['required', 'integer', 'min:0', 'max:720'],
            'max_days_ahead' => ['required', 'integer', 'min:1', 'max:730'],
            'recall_interval_days' => ['nullable', 'integer', 'min:1', 'max:1825'],
            'is_referral_required' => ['boolean'],
            'is_prior_auth_required' => ['boolean'],
            'approval_policy' => ['required', Rule::enum(ApprovalPolicy::class)],
            'approve_waiting' => ['boolean'],   // with "no approval": approve the requests already waiting too
            'can_agent_book' => ['boolean'],
            'can_patient_book' => ['boolean'],
            'has_new_patient_forms' => ['boolean'],
            // a fee is billed as a code (a free consultation needs none)
            // and is a main code: an add-on is never what a session is billed as first
            'procedure_code' => [Rule::requiredIf(fn () => (float) $this->input('fee') > 0), 'nullable', Rule::in(constant_codes('procedure_codes')), Rule::notIn(Constant::ADD_ON_PROCEDURE_CODES)],
            'fee' => ['nullable', 'numeric', 'min:0', 'max:99999'],   // dollars, as typed
            'is_active' => ['boolean'],
            'providers' => ['array'],
            'providers.*' => ['string', Rule::exists('providers', 'ulid')->where('organization_id', tenant_id())],
        ];
    }

    public function messages(): array
    {
        return [
            'code.unique' => clinic_words('Another :visit type uses this code.'),
            'code.regex' => 'Use capital letters, digits and dashes only (e.g. NP-60).',
            'procedure_code.required' => 'A fee needs the code it is billed as.',
            'procedure_code.not_in' => 'An add-on code is billed beside a main code: choose the main one.',
        ];
    }

    /** @return array<int, callable(Validator): void> who it's for stays once it has sessions; online booking is for one person */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $type = $this->route('appointmentType');
            if ($type instanceof AppointmentType && $type->audience->value !== $this->input('audience') && $type->appointments()->exists()) {
                $validator->errors()->add('audience', clinic_words("It has :visits booked: who it's for stays as it is. Add a new type instead."));
            }
            if ($this->input('audience') !== TypeAudience::Individual->value && $this->boolean('can_patient_book')) {
                $validator->errors()->add('can_patient_book', clinic_words('Online booking is for one person: a couple or family is set up by the clinic.'));
            }
        }];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['code' => Str::upper(trim((string) $this->input('code')))]);
    }

    /** @return array<string, mixed> appointment_types columns */
    public function typeAttributes(): array
    {
        $flags = ['is_referral_required', 'is_prior_auth_required', 'can_agent_book', 'can_patient_book', 'has_new_patient_forms', 'is_active'];

        return [
            ...$this->safe()->except([...$flags, 'providers', 'min_notice_hours', 'approve_waiting', 'specialty', 'fee']),
            'fee_cents' => $this->filled('fee') ? to_cents($this->input('fee')) : null,
            // a clinic with one specialty never names it: the database gives the type that one
            ...$this->filled('specialty') ? ['specialty_id' => Specialty::idFor($this->input('specialty'))] : [],
            ...collect($flags)->mapWithKeys(fn (string $flag) => [$flag => $this->boolean($flag, in_array($flag, ['can_agent_book', 'has_new_patient_forms', 'is_active'], true))])->all(),
            'min_notice_minutes' => (int) $this->input('min_notice_hours') * 60,
        ];
    }

    /** @return list<int> ids of the providers who offer the type */
    public function providerIds(): array
    {
        return Provider::whereIn('ulid', $this->input('providers', []))->pluck('id')->all();
    }
}
