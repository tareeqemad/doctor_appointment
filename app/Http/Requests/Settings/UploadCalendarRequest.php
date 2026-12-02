<?php

namespace App\Http\Requests\Settings;

use App\Enums\TypeAudience;
use App\Enums\VisitMode;
use App\Models\AppointmentType;
use App\Models\Location;
use App\Models\Provider;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** An old calendar to bring the sessions ahead from: its link or file, whose calendar it is, and how its sessions are booked. */
class UploadCalendarRequest extends FormRequest
{
    /** Clinic admins only (route middleware can:settings.manage). */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'link' => ['nullable', 'required_without:file', 'string', 'max:2000', 'regex:#^(https|webcal)://#i'],
            'file' => ['nullable', 'required_without:link', 'file', 'extensions:ics', 'max:5120'],
            'provider' => ['required', 'string', Rule::exists('providers', 'ulid')->where('organization_id', tenant_id())->where('is_active', true)],
            'location' => ['required', 'string', Rule::exists('locations', 'ulid')->where('organization_id', tenant_id())->where('is_active', true)],
            'type' => ['required', 'string', Rule::exists('appointment_types', 'code')->where('organization_id', tenant_id())->where('is_active', true)->where('audience', TypeAudience::Individual->value)],
            'visit_mode' => ['nullable', Rule::enum(VisitMode::class)],   // for the types that can be either; the others have their own
            'remind' => ['boolean'],
            'source_system' => ['required', 'string', 'max:100'],   // whose IDs the entries carry: the client list imported from it
        ];
    }

    public function messages(): array
    {
        return [
            'link.required_without' => 'Paste the calendar link, or choose its .ics file.',
            'link.regex' => 'Paste the calendar\'s https:// (or webcal://) link.',
            'file.extensions' => 'Choose the calendar\'s .ics file.',
        ];
    }

    /** @return array<int, callable(Validator): void> the default type is one the provider offers */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $offered = AppointmentType::where('code', $this->input('type'))->whereHas('providers', fn ($q) => $q->where('ulid', $this->input('provider')))->exists();
            if ($validator->errors()->isEmpty() && ! $offered) {
                $validator->errors()->add('type', 'That provider doesn\'t offer this type.');
            }
        }];
    }

    /** @return array{provider_id: int, location_id: int, appointment_type_id: int, visit_mode: ?string, remind: bool, source_system: string} */
    public function settings(): array
    {
        return [
            'provider_id' => Provider::where('ulid', $this->input('provider'))->value('id'),
            'location_id' => Location::where('ulid', $this->input('location'))->value('id'),
            'appointment_type_id' => AppointmentType::where('code', $this->input('type'))->value('id'),
            'visit_mode' => $this->input('visit_mode'),
            'remind' => $this->boolean('remind'),
            'source_system' => trim($this->input('source_system')),
        ];
    }
}
