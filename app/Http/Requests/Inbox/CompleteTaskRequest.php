<?php

namespace App\Http\Requests\Inbox;

use Illuminate\Foundation\Http\FormRequest;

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
