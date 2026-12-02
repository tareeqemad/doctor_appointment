<?php

namespace App\Http\Requests\Inbox;

use App\Enums\TypeAudience;
use App\Enums\VisitMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Which visit to offer times for (the preview in "Text times"). */
class FindTimesToTextRequest extends FormRequest
{
    /** Route middleware can:tasks.work. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'appointment_type' => ['required', 'string', Rule::exists('appointment_types', 'code')->where('organization_id', tenant_id())->where('is_active', true)->where('audience', TypeAudience::Individual->value)],   // a texted time is booked for one person
            'provider' => ['nullable', 'string', Rule::exists('providers', 'ulid')->where('organization_id', tenant_id())->where('is_active', true)],
            'visit_mode' => ['required', Rule::enum(VisitMode::class)],
        ];
    }
}
