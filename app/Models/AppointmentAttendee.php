<?php

namespace App\Models;

use App\Enums\Attendance;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuditTrail;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One person in one session, and whether they came: the record of who was seen. The database adds a
 * session's people when it's booked and marks them when it's held or missed (appointment tables'
 * trigger); a person who didn't come to a session held with others is marked here by staff.
 *
 * @property Attendance $attendance
 */
class AppointmentAttendee extends Model
{
    use BelongsToOrganization, RecordsAuditTrail, RecordsAuthors;

    protected $fillable = ['appointment_id', 'patient_id', 'attendance'];

    protected function casts(): array
    {
        return ['attendance' => Attendance::class];
    }

    /** @return BelongsTo<Appointment, $this> */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}
