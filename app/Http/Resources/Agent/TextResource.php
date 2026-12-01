<?php

namespace App\Http\Resources\Agent;

use App\Models\PatientMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A patient's text for Pulse to read for a crisis: the words and when, and whether the number is on a
 * chart (no name, no number: Pulse needs neither to read it).
 *
 * @mixin PatientMessage
 */
class TextResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'body' => $this->body,
            'received_at' => $this->created_at->toIso8601String(),
            'from_known_patient' => $this->patient_id !== null,
        ];
    }
}
