<?php

namespace App\Http\Requests\Inbox;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CompleteTaskRequest extends FormRequest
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
            'tasks' => ['required', 'array', 'min:1', 'max:200'],
            'tasks.*' => ['string', Rule::exists('tasks', 'ulid')->where('organization_id', tenant_id())],
            'resolution' => ['required', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'resolution.required' => 'Say in a few words what was done (e.g. "Called back, booked Thursday").',
        ];
    }
}
