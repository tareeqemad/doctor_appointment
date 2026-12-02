<?php

namespace App\Http\Requests\Settings;

use App\Enums\TypeAudience;
use App\Enums\VisitMode;
use App\Models\AppointmentType;
use App\Models\Location;
use App\Models\Provider;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
            'visit_mode' => ['required', Rule::enum(VisitMode::class)],
            'remind' => ['boolean'],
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

    /** @return array{provider_id: int, location_id: int, appointment_type_id: int, visit_mode: string, remind: bool} */
    public function settings(): array
    {
        return [
            'provider_id' => Provider::where('ulid', $this->input('provider'))->value('id'),
            'location_id' => Location::where('ulid', $this->input('location'))->value('id'),
            'appointment_type_id' => AppointmentType::where('code', $this->input('type'))->value('id'),
            'visit_mode' => $this->input('visit_mode'),
            'remind' => $this->boolean('remind'),
        ];
    }
}
