<?php

namespace App\Http\Requests\Inbox;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Text times to the patients of several tasks, each for their usual visit. */
class TextTimesToManyRequest extends FormRequest
{
    /** At most this many in one go: each one looks up two weeks of times. */
    public const MAX_TASKS = 50;

    /** Route middleware can:tasks.work. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'tasks' => ['required', 'array', 'min:1', 'max:'.self::MAX_TASKS],
            'tasks.*' => ['string', 'distinct', Rule::exists('tasks', 'ulid')->where('organization_id', tenant_id())],
        ];
    }
}
