<?php

namespace App\Http\Requests\Settings;

use App\Enums\AllowedVisitMode;
use App\Enums\AppointmentCategory;
use App\Enums\ApprovalPolicy;
use App\Models\AppointmentType;
use App\Models\Provider;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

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
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['code' => Str::upper(trim((string) $this->input('code')))]);
    }

    /** @return array<string, mixed> appointment_types columns */
    public function typeAttributes(): array
    {
        $flags = ['is_referral_required', 'is_prior_auth_required', 'can_agent_book', 'can_patient_book', 'is_active'];

        return [
            ...$this->safe()->except([...$flags, 'providers', 'min_notice_hours', 'approve_waiting']),
            ...collect($flags)->mapWithKeys(fn (string $flag) => [$flag => $this->boolean($flag, in_array($flag, ['can_agent_book', 'is_active'], true))])->all(),
            'min_notice_minutes' => (int) $this->input('min_notice_hours') * 60,
        ];
    }

    /** @return list<int> ids of the providers who offer the type */
    public function providerIds(): array
    {
        return Provider::whereIn('ulid', $this->input('providers', []))->pluck('id')->all();
    }
}
