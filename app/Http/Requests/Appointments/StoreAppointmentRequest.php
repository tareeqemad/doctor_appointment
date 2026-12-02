<?php

namespace App\Http\Requests\Appointments;

use App\Enums\AllowedVisitMode;
use App\Enums\VisitMode;
use App\Models\AppointmentType;
use App\Models\ClientGroup;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** A visit booked by staff into an open time (the time itself is checked by BookAppointment). */
class StoreAppointmentRequest extends FormRequest
{
    /** Route middleware can:appointments.book. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'patient' => ['required', 'string', Rule::exists('patients', 'ulid')->where('organization_id', tenant_id())],
            'type' => ['required', 'string', Rule::exists('appointment_types', 'code')->where('organization_id', tenant_id())->where('is_active', true)],
            'provider' => ['required', 'string', Rule::exists('providers', 'ulid')->where('organization_id', tenant_id())],
            'location' => ['required', 'string', Rule::exists('locations', 'ulid')->where('organization_id', tenant_id())],
            'starts_at' => ['required', 'date'],
            'visit_mode' => ['required', Rule::enum(VisitMode::class)],
            'group' => ['nullable', 'string', Rule::exists('client_groups', 'ulid')->where('organization_id', tenant_id())->whereNull('ended_on')],   // a couple or family session
            'patient_note' => ['nullable', 'string', 'max:500'],
            'repeat_every_weeks' => ['nullable', 'integer', 'between:1,4'],
            'visits' => ['nullable', 'required_with:repeat_every_weeks', 'integer', 'between:2,52'],
        ];
    }

    public function messages(): array
    {
        return [
            'patient.required' => clinic_words('Choose the :person.'),
            'starts_at.required' => 'Choose a time.',
        ];
    }

    /** The couple or family the session is for, if any (after(): the person picked is in it). */
    public function group(): ?ClientGroup
    {
        return $this->filled('group') ? ClientGroup::with('primaryPatient')->firstWhere('ulid', $this->input('group')) : null;
    }

    /** @return array<int, callable(Validator): void> the person is in the couple or family; the visit mode is one the type allows */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $group = $this->group();
            if ($group && ! $group->members()->where('ulid', $this->input('patient'))->exists()) {
                $validator->errors()->add('group', "They aren't in {$group->load('members')->name}.");
            }
        }, function (Validator $validator): void {
            $type = AppointmentType::firstWhere('code', $this->input('type'));
            if ($type && $type->allowed_visit_mode !== AllowedVisitMode::Either && $type->allowed_visit_mode->value !== $this->input('visit_mode')) {
                $validator->errors()->add('visit_mode', "{$type->name} is {$type->allowed_visit_mode->label()} only.");
            }
        }];
    }
}
