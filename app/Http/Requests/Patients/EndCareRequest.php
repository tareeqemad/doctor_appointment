<?php

namespace App\Http\Requests\Patients;

use App\Models\Patient;
use App\Models\Task;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Why a client's care ended: one of the clinic's reasons. */
class EndCareRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'reason' => ['required', Rule::in(constant_codes('ended_care_reasons'))],
            'cancel_visits' => ['boolean'],
            'task' => ['nullable', 'string', Rule::exists('tasks', 'ulid')->where('organization_id', tenant_id())],   // ended from an inbox item: it closes too
        ];
    }

    /** The inbox item the care was ended from, if any, and only if it's this client's. */
    public function task(Patient $client): ?Task
    {
        return $this->validated('task') ? Task::where('ulid', $this->validated('task'))->where('patient_id', $client->id)->first() : null;
    }

    public function messages(): array
    {
        return ['reason.required' => 'Choose why their care ended.'];
    }
}
