<?php

namespace App\Http\Resources;

use App\Models\Patient;
use Carbon\CarbonImmutable;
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
    /** @param  string  $timezone  the clinic's, for the session dates */
    public function __construct(Patient $patient, private string $timezone)
    {
        parent::__construct($patient);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'ulid' => $this->ulid,
            'full_name' => $this->full_name,
            'initials' => $this->initials,
            'mrn' => $this->mrn,
            'date_of_birth' => $this->date_of_birth?->format('m/d/Y'),
            'age' => $this->age,
            'phone' => $this->primaryPhone?->formatted,
            'status' => badge($this->status),
            'last_session' => $this->sessionDate($this->last_session_at),
            'next_session' => $this->sessionDate($this->next_session_at),
            'together' => (bool) $this->is_seen_together,   // also seen with a partner or family
        ];
    }

    /**
     * A session date as the list shows it: the day in the clinic's time, and how far off.
     *
     * @return array{date: string, ago: string}|null
     */
    private function sessionDate(?string $at): ?array
    {
        if ($at === null) {
            return null;
        }
        $when = CarbonImmutable::parse($at)->setTimezone($this->timezone);

        return ['date' => $when->format('M j, Y'), 'ago' => $when->diffForHumans(['parts' => 1])];
    }
}
