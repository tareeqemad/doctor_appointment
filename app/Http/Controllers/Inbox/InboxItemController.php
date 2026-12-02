<?php

namespace App\Http\Controllers\Inbox;

use App\Actions\Audit\RecordAuditEvent;
use App\Actions\Messages\ReplyByText;
use App\Actions\Tasks\RecordCallbackOutcome;
use App\Enums\AppointmentStatus;
use App\Enums\AuditAction;
use App\Enums\Direction;
use App\Enums\MessageStatus;
use App\Enums\PatientStatus;
use App\Enums\Speaker;
use App\Enums\TaskOutcome;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inbox\ReplyByTextRequest;
use App\Models\AgentConversation;
use App\Models\AgentMessage;
use App\Models\Appointment;
use App\Models\ClinicSettings;
use App\Models\Patient;
use App\Models\PatientMessage;
use App\Models\SlotOffer;
use App\Models\Task;
use App\Models\TaskAttempt;
use App\Models\TaskComment;
use App\Services\AvailabilityService;
use App\Services\CallerMatcher;
use App\Services\CallerRisk;
use App\Services\TimesToOffer;
use Illuminate\Http\JsonResponse;

/**
 * The detail pane of the inbox (JSON, loaded when a line is opened): the patient, what Pulse heard and
 * did, and the visit. Opening one reads patient data, so it is audited.
 */
class InboxItemController extends Controller
{
    public function __construct(private AvailabilityService $availability) {}

    public function task(Task $task, RecordAuditEvent $recordAuditEvent, CallerMatcher $callerMatcher, TimesToOffer $timesToOffer, CallerRisk $callerRisk): JsonResponse
    {
        $task->load('texts.createdBy', 'comments.createdBy', 'patient.primaryPhone', 'patient.phones', 'handoffs.conversation.messages', 'handoffs.escalationRule', 'attempts.createdBy', 'claimedBy', 'completedBy', 'slotOffers.location', 'slotOffers.link',
            'appointment.appointmentType', 'appointment.provider', 'appointment.location', 'appointment.agentConversation.messages', 'appointment.rescheduledFrom.location');
        $isRequest = $task->task_type === TaskType::BookingApproval;
        $recordAuditEvent->handle(AuditAction::View, $task->patient ?? $task);

        // Who it might be, while nobody is linked: each chart shown is a chart seen (audited). A clinic
        // that doesn't show unverified names sees only how many charts carry the number.
        $showNames = ClinicSettings::current()->show_caller_name;
        $candidates = $task->patient === null && $task->status !== TaskStatus::Done ? $callerMatcher->candidates($task) : collect();
        if ($showNames) {
            $candidates->each(fn (array $candidate) => $recordAuditEvent->handle(AuditAction::View, $candidate['patient']));
        }
        $confirmed = $task->identityVerifications()->where('is_successful', true)->with('createdBy')->latest('id')->first();

        return response()->json([
            'ulid' => $task->ulid,
            'kind' => 'task',
            'title' => $task->title,
            'type' => $task->task_type->label(),
            'reason' => $task->handoffs->last()?->reason_code->label(),
            'rule' => $task->handoffs->last()?->escalationRule?->name,
            'callback_phone' => phone_format($task->callback_phone),
            'callback_tel' => $task->callback_phone,
            'caller_name' => $showNames ? $task->callerName() : null,
            'charts_on_number' => $showNames ? null : $candidates->count(),
            'candidates' => ! $showNames ? [] : $candidates->map(fn (array $candidate) => [
                ...$this->patient($candidate['patient']),
                'ulid' => $candidate['patient']->ulid,
                'name_matches' => $candidate['name_matches'],
                'on' => $candidate['on'],
            ])->all(),
            // what says "check before discussing anything", and whether a texted code already did
            'risk' => $task->status === TaskStatus::Done ? [] : collect($callerRisk->forCallback($task))->map->label()->all(),
            'identity_confirmed' => $confirmed ? ['by' => $confirmed->createdBy?->name, 'at' => $confirmed->created_at->diffForHumans()] : null,
            'can_send_code' => $task->status !== TaskStatus::Done && $confirmed === null && $task->patient?->textablePhone() !== null,
            // a linked chart without the number we'd call: worth asking whether it's new
            'callback_not_on_chart' => $task->patient !== null && $task->callback_phone_hash !== null
                && ! $task->patient->phones->contains('number_hash', $task->callback_phone_hash),
            'is_callback' => $task->status !== TaskStatus::Done && ! $isRequest,
            'request' => $isRequest ? $this->visitRequest($task) : null,
            'tries' => $task->attempts->map(fn (TaskAttempt $attempt) => [
                'outcome' => $attempt->outcome->label(),
                'note' => $attempt->note,
                'by' => $attempt->createdBy?->name,
                'at' => $attempt->created_at->diffForHumans(),
            ]),
            'retry_at' => $task->status === TaskStatus::Waiting ? $task->due_at?->diffForHumans() : null,
            'outcomes' => enum_options(TaskOutcome::class),
            'max_tries' => RecordCallbackOutcome::MAX_TRIES,
            'can_text_times' => $canTextTimes = $task->status !== TaskStatus::Done && ! $isRequest && $task->patient?->textablePhone() !== null,
            // what "Text times" starts from: the patient's usual visit (they can change it)
            'offer_defaults' => $canTextTimes && ($usual = $timesToOffer->usualVisit($task->patient)) ? [
                'appointment_type' => $usual['type']->code,
                'provider' => $usual['provider']?->ulid ?? '',
                'visit_mode' => $usual['visit_mode']->value,
            ] : null,
            'texted_times' => $this->textedTimes($task),
            // the patient's texts and a person's replies, and whether a person can text back now
            'texts' => $task->texts->map(fn (PatientMessage $text) => [
                'from' => $text->direction === Direction::Inbound ? 'patient' : 'staff',
                'body' => $text->body,
                'by' => $text->direction === Direction::Inbound ? null : ($text->createdBy?->name ?? 'Vistora'),
                'at' => $text->created_at->diffForHumans(),
                'failed' => $text->status === MessageStatus::Failed,
            ]),
            'can_text' => $task->callback_phone !== null && ! $isRequest,
            // a person on file who isn't a request: book them from here (the calendar opens with them picked)
            'can_book' => $task->patient !== null && ! $isRequest && $task->status !== TaskStatus::Done && request()->user()->can('appointments.book'),
            // they say they won't continue: end their care, with why, right from the call
            // never on a crisis: ending someone's care is not an answer to a call for help
            'can_end_care' => $task->patient?->status === PatientStatus::Active && ! $isRequest && $task->priority !== TaskPriority::Stat && $task->status !== TaskStatus::Done && request()->user()->can('patients.edit'),
            'text_blocked' => $isRequest ? null : ReplyByText::whyNot($task),
            'text_max' => ReplyByTextRequest::MAX_LENGTH,
            // what Vistora and people noted on the task (a crisis read, a text that couldn't reach them)
            'notes' => $task->comments->map(fn (TaskComment $note) => [
                'body' => $note->body,
                'by' => $note->createdBy?->name ?? 'Vistora',
                'at' => $note->created_at->diffForHumans(),
            ]),
            'priority' => $task->priority->value,
            'priority_label' => $task->priority->label(),
            // a task a patient's text started says so (Vistora made it, but they asked)
            'created' => ($task->texts->first()?->direction === Direction::Inbound ? 'Patient texted' : $task->created_by_type->label()).' · '.$task->created_at->diffForHumans(),
            'due' => $task->due_at?->diffForHumans(),
            'claimed_by' => $task->claimedBy?->name,
            'is_mine' => $task->claimed_by_user_id === auth()->id(),
            'done' => $task->completed_at ? ['by' => $task->completedBy?->name, 'at' => $task->completed_at->diffForHumans(), 'resolution' => $task->resolution] : null,
            'patient' => $this->patient($task->patient),
            // Every call that led here, oldest first (a caller who called again added to this task).
            'conversations' => $isRequest
                ? array_values(array_filter([$this->conversation($task->appointment->agentConversation)]))
                : $task->handoffs->map(fn ($handoff) => $this->conversation($handoff->conversation))->values(),
        ]);
    }

    /** A visit request (booking_approval task): the visit to answer, whether it can still be answered, and what it would replace. */
    private function visitRequest(Task $task): array
    {
        $visit = $task->appointment;
        $when = fn (Appointment $at) => $at->starts_at->setTimezone($at->location->timezone)->format('l, F j \a\t g:i A');
        $movesFrom = $visit->rescheduledFrom?->status === AppointmentStatus::Confirmed ? $visit->rescheduledFrom : null;

        return [
            'appointment' => $visit->ulid,
            'title' => "{$visit->appointmentType->name} with {$visit->provider->full_name}",
            'when' => $when($visit),
            'where' => $visit->visit_mode->value === 'telehealth' ? 'Video visit' : $visit->location->name,
            'booked_by' => $visit->booked_by_type->label(),
            'note' => $visit->patient_note,
            'answer_by' => $task->status !== TaskStatus::Done ? $task->due_at?->diffForHumans() : null,
            // a move waiting for approval: the visit that stands until it's answered
            'moves_from' => $movesFrom ? $when($movesFrom) : null,
            'can_answer' => $canAnswer = $task->status !== TaskStatus::Done && $visit->status === AppointmentStatus::Requested,
            // what "new patients only" checked when it was booked, and whether the time can still be kept
            'checks' => $visit->approval_checks ?? [],
            'cant_keep' => $canAnswer ? $this->availability->whyNotOpen($visit) : null,
            // approved by the clinic's rules: why, and whether it can still be turned down
            'auto_approved' => $visit->auto_approved_because?->label(),
            'status_label' => in_array($visit->status, AppointmentStatus::stillToCome(), true) ? null : $visit->status->label(),
            'can_withdraw' => $visit->auto_approved_because !== null && $visit->status === AppointmentStatus::Confirmed && $visit->starts_at->isFuture(),
        ];
    }

    /** @return array{sent: string, is_expired: bool, times: list<array{when: string, is_picked: bool}>}|null the last times texted instead of calling */
    private function textedTimes(Task $task): ?array
    {
        $latest = $task->slotOffers->groupBy('patient_access_token_id')->sortKeys()->last();

        return $latest ? [
            'sent' => $latest->first()->created_at->diffForHumans(),
            'is_expired' => $latest->first()->link->expires_at->isPast(),
            'times' => $latest->map(fn (SlotOffer $offer) => [
                'when' => $offer->starts_at->setTimezone($offer->location->timezone)->format('D, M j g:i A'),
                'is_picked' => $offer->appointment_id !== null,
            ])->values()->all(),
        ] : null;
    }

    private function patient(?Patient $patient): ?array
    {
        return $patient ? [
            'ulid' => $patient->ulid,
            'name' => $patient->full_name,
            'detail' => "DOB {$patient->date_of_birth->format('m/d/Y')} · MRN {$patient->mrn}",
            'phone' => $patient->primaryPhone?->formatted,
        ] : null;
    }

    private function conversation(?AgentConversation $conversation): ?array
    {
        return $conversation ? [
            'channel' => $conversation->channel->value,
            'started' => $conversation->created_at->diffForHumans(),
            'summary' => $conversation->summary,
            // what was said: Pulse's tool turns (by text) are in the log, not the transcript
            'messages' => $conversation->messages
                ->filter(fn (AgentMessage $message) => in_array($message->speaker, [Speaker::Patient, Speaker::Agent, Speaker::Staff], true) && $message->content !== '')
                ->map(fn (AgentMessage $message) => ['speaker' => $message->speaker->value, 'content' => $message->content])
                ->values(),
        ] : null;
    }
}
