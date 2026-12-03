<?php

namespace App\Models;

use App\Enums\Channel;
use App\Enums\Direction;
use App\Enums\MessageAuthor;
use App\Enums\MessageStatus;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasPublicUlid;
use App\Models\Concerns\RecordsAuthors;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Every SMS / email to or from a patient. Never edited. */
class PatientMessage extends Model
{
    use BelongsToOrganization, HasPublicUlid, RecordsAuthors;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => MessageStatus::class,
            'direction' => Direction::class,
            'channel' => Channel::class,
            'author_type' => MessageAuthor::class,
            'body' => 'encrypted',
            'sent_at' => 'datetime',
            'send_after' => 'datetime',
            'triaged_at' => 'datetime',
            'must_reach' => 'boolean',
        ];
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** @return BelongsTo<PatientContact, $this> a client under 18's guardian it went to, or came from */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(PatientContact::class, 'patient_contact_id');
    }

    /** @return BelongsTo<Appointment, $this> the session it is about, if any */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    /** @return BelongsTo<Task, $this> an inbound text: the inbox task it went to */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /** @return BelongsTo<AgentConversation, $this> an inbound text Pulse answers: its conversation */
    public function agentConversation(): BelongsTo
    {
        return $this->belongsTo(AgentConversation::class);
    }

    /** Inbound texts Pulse hasn't read yet. */
    public function scopeToTriage(Builder $query): Builder
    {
        return $query->where('direction', Direction::Inbound)->whereNull('triaged_at');
    }
}
