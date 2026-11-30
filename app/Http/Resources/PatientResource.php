<?php

namespace App\Http\Resources;

use App\Models\Patient;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A patient row on the Patients index. Only the fields the table shows: these props
 * are sent to the browser as JSON, so nothing else leaves the server.
 *
 * @mixin Patient
 */
class PatientResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'ulid' => $this->ulid,
            'full_name' => $this->full_name,
            'initials' => $this->initials,
            'mrn' => $this->mrn,
            'date_of_birth' => $this->date_of_birth->format('m/d/Y'),
            'age' => $this->age,
            'sex' => $this->sex_at_birth->short(),
            'sex_label' => $this->sex_at_birth->label(),
            'phone' => $this->primaryPhone?->formatted,
            'status' => badge($this->status),
            'registered_on' => $this->created_at->format('M j, Y'),
        ];
    }
}
