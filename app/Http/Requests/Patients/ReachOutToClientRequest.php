<?php

namespace App\Http\Requests\Patients;

use App\Enums\ClientStage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Reach out to a new inquiry or a client due a follow-up (the stages the inbox can help with). */
class ReachOutToClientRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['stage' => ['required', Rule::in([ClientStage::Inquiry->value, ClientStage::FollowUp->value])]];
    }

    public function stage(): ClientStage
    {
        return ClientStage::from($this->validated('stage'));
    }
}
