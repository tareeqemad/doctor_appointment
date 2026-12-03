<?php

namespace App\Http\Requests\Patients;

use App\Models\Patient;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** One more person in a couple or family (route middleware can:patients.edit). */
class AddPatientGroupMemberRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['person' => ['required', 'string', Rule::exists('patients', 'ulid')->where('organization_id', tenant_id())]];
    }

    public function person(): Patient
    {
        return Patient::where('ulid', $this->validated('person'))->firstOrFail();
    }
}
