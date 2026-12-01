<?php

namespace App\Http\Controllers\Inbox;

use App\Enums\AllowedVisitMode;
use App\Enums\AppointmentStatus;
use App\Enums\HandoffReason;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\VisitMode;
use App\Filters\InboxFilter;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\AppointmentType;
use App\Models\ClinicSettings;
use App\Models\Location;
use App\Models\Provider;
use App\Models\Task;
use App\Support\Inbox\InboxContext;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Inbox: what needs a person, built for hundreds of items a day. Tabs with counts, one dense line per
 * item (paginated), the details beside it (loaded on click), and a crisis pinned above every tab.
 * The tab is in the URL (no patient data); filters are POSTed and kept in the session.
 */
class InboxController extends Controller
{
    /** Tab => what it holds. */
    public const TABS = [
        'urgent' => 'Urgent',
        'callbacks' => 'Call back',
        'approvals' => 'Approvals',
        'mine' => 'Mine',
        'done' => 'Done today',
    ];

    private const PER_PAGE = 50;

    /** How far back Approvals → "Approved by rules" lists what the clinic's rules approved. */
    private const AUTO_APPROVED_DAYS = 7;

    private ?string $timezone = null;

    private ?bool $showCallerNames = null;

    private ?InboxContext $context = null;

    public function index(Request $request): Response
    {
        $tab = array_key_exists((string) $request->query('tab'), self::TABS) ? $request->query('tab') : 'urgent';
        $showAutoApproved = $tab === 'approvals' && $request->query('show') === 'auto';   // Approvals: waiting, or what the clinic's rules approved
        $filters = InboxFilter::current();
        $search = $filters->values()['search'] ?? null;

        $items = match (true) {
            $showAutoApproved => $this->autoApproved($search)->simplePaginate(self::PER_PAGE)->through(fn (Appointment $visit) => $this->requestRow($visit)),
            $tab === 'approvals' => $this->requests($search)->simplePaginate(self::PER_PAGE)->through(fn (Appointment $visit) => $this->requestRow($visit)),
            default => $this->tasks($tab)->filter($filters)->simplePaginate(self::PER_PAGE)->through(fn (Task $task) => $this->taskRow($task)),
        };

        $oldestCrisis = $this->tasks('urgent')->reorder()->oldest()->value('created_at');

        return Inertia::render('inbox/Index', [
            'tab' => $tab,
            'showAutoApproved' => $showAutoApproved,
            'autoApprovedCount' => fn () => $tab === 'approvals' ? $this->autoApproved(null)->count() : null,
            'items' => Inertia::scroll(fn () => $items)->matchOn('data.ulid'),
            'counts' => fn () => collect(self::TABS)->map(fn ($label, $key) => [
                'key' => $key,
                'label' => $label,
                'count' => $key === 'approvals' ? $this->requests(null)->count() : $this->tasks($key)->count(),
            ])->values(),
            'ready' => fn () => Task::readyFor($request->user())->count(),
            'crisis' => fn () => $oldestCrisis ? ['count' => $this->tasks('urgent')->count(), 'oldest' => $oldestCrisis->diffForHumans(syntax: true)] : null,
            'filters' => $filters->values(),
            'reasons' => enum_options(HandoffReason::class),
            // what "Text times" can offer: the visits the clinic runs and who sees them
            'offerTypes' => fn () => AppointmentType::where('is_active', true)->orderBy('name')->get()->map(fn (AppointmentType $type) => [
                'value' => $type->code,
                'label' => $type->name,
                'modes' => $type->allowed_visit_mode === AllowedVisitMode::Either ? enum_options(VisitMode::class) : [['value' => $type->allowed_visit_mode->value, 'label' => $type->allowed_visit_mode->label()]],
            ]),
            'offerProviders' => fn () => Provider::where('is_active', true)->orderBy('last_name')->get()->map(fn (Provider $provider) => ['value' => $provider->ulid, 'label' => "{$provider->first_name} {$provider->last_name}"]),
            'assignedOptions' => collect(InboxFilter::ASSIGNED)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
        ]);
    }

    /** Filter form target: remember the filters, then show the inbox (Post/Redirect/Get). */
    public function filter(Request $request): RedirectResponse
    {
        InboxFilter::remember($request);

        return to_route('inbox', array_filter(['tab' => $request->query('tab'), 'show' => $request->query('show')]));
    }

    /** @return Builder<Task> the tasks of a tab, most urgent and oldest due first */
    private function tasks(string $tab): Builder
    {
        $open = [TaskStatus::Open, TaskStatus::Claimed, TaskStatus::Waiting];

        return InboxContext::withVisitFacts(Task::query()->select('tasks.*'), 'tasks')
            ->with('patient', 'agentHandoff.escalationRule', 'handoffs.conversation', 'claimedBy', 'latestSlotOffer.link', 'latestAttempt')
            ->withExists(['slotOffers as picked_texted_time' => fn ($q) => $q->whereNotNull('appointment_id')])
            ->withCount('handoffs', 'attempts')
            ->when($tab === 'urgent', fn ($q) => $q->whereIn('status', $open)->where('priority', TaskPriority::Stat))
            ->when($tab === 'callbacks', fn ($q) => $q->whereIn('status', $open)->where('priority', '<>', TaskPriority::Stat))
            ->when($tab === 'mine', fn ($q) => $q->whereIn('status', $open)->where('claimed_by_user_id', auth()->id()))
            ->when($tab === 'done', fn ($q) => $q->where('status', TaskStatus::Done)->where('completed_at', '>=', now()->startOfDay()))
            ->when($tab === 'done', fn ($q) => $q->orderByDesc('completed_at'), fn ($q) => $q
                // the same buckets the page groups by: overdue, due within the hour, later, no due time, trying again later
                ->orderByRaw(
                    'CASE WHEN status = ? AND due_at > ? THEN 4 WHEN due_at IS NULL THEN 3 WHEN due_at < ? THEN 0 WHEN due_at <= ? THEN 1 ELSE 2 END',
                    [TaskStatus::Waiting->value, now(), now(), now()->addHour()],
                )
                ->mostUrgentFirst()
                ->orderBy('due_at'))
            ->orderBy('id');
    }

    /** @return Builder<Appointment> visits waiting for approval, soonest first */
    private function requests(?string $search): Builder
    {
        return $this->visitRequests($search)
            ->where('status', AppointmentStatus::Requested)
            ->where('starts_at', '>', now())
            ->orderBy('starts_at')
            ->orderBy('id');
    }

    /** @return Builder<Appointment> visits as the Approvals tab lists them, with what their line shows */
    private function visitRequests(?string $search): Builder
    {
        return InboxContext::withVisitFacts(Appointment::query()->select('appointments.*'), 'appointments')
            ->with('patient', 'appointmentType', 'provider', 'location', 'agentConversation.identityVerifications')
            ->when($search, fn ($q, $term) => $q->whereHas('patient', fn ($p) => $p->whereLike('first_name', "%{$term}%")->orWhereLike('last_name', "%{$term}%")));
    }

    /** @return Builder<Appointment> visits the clinic's rules approved lately, the latest first: for a person to look over */
    private function autoApproved(?string $search): Builder
    {
        return $this->visitRequests($search)
            ->whereNotNull('auto_approved_because')
            ->where('approved_at', '>=', now()->subDays(self::AUTO_APPROVED_DAYS))
            ->orderByDesc('approved_at')
            ->orderByDesc('id');
    }

    /** One dense line: who, why, how long it waited, who has it. */
    private function taskRow(Task $task): array
    {
        return [
            'ulid' => $task->ulid,
            'kind' => 'task',
            // the chart's name; else the name the caller gave (marked: not verified); else their number
            'who' => $task->patient?->full_name ?? $this->statedName($task) ?? phone_format($task->callback_phone) ?? 'Unknown caller',
            'who_is_unverified' => $task->patient === null && $this->statedName($task) !== null,
            'texted' => $this->textedState($task),
            // what they want, in Pulse's words; a crisis leads with the rule so it reads at a glance
            'what' => collect([$task->agentHandoff?->escalationRule?->name, $task->title])->filter()->implode(' · '),
            'context' => $this->context()->forTask($task),
            'priority' => $task->priority->value,
            'waiting_minutes' => (int) $task->created_at->diffInMinutes(now()),
            'due_in_minutes' => $task->due_at ? (int) now()->diffInMinutes($task->due_at, false) : null,
            'claimed_by' => $task->claimedBy ? mb_strtoupper(mb_substr($task->claimedBy->name, 0, 2)) : null,
            'is_mine' => $task->claimed_by_user_id === auth()->id(),
            'is_done' => $task->status === TaskStatus::Done,
            'is_waiting' => $task->status === TaskStatus::Waiting && $task->due_at?->isFuture(),
            'retry_at' => $task->status === TaskStatus::Waiting ? $this->clock($task->due_at) : null,
            'contacts' => $task->handoffs_count,
            'tries' => $task->attempts_count,
        ];
    }

    private function context(): InboxContext
    {
        return $this->context ??= new InboxContext($this->timezone());
    }

    /** The name the caller gave, when the clinic shows unverified names (Settings → Clinic). */
    private function statedName(Task $task): ?string
    {
        $this->showCallerNames ??= ClinicSettings::current()->show_caller_name;

        return $this->showCallerNames ? $task->callerName() : null;
    }

    /** How the latest texted times are going: sent, opened (the link was looked at), ended (expired or replaced, nothing picked), picked; null when none were texted. */
    private function textedState(Task $task): ?string
    {
        $link = $task->latestSlotOffer?->link;

        return match (true) {
            $link === null => null,
            (bool) $task->picked_texted_time => 'picked',
            $link->revoked_at !== null || $link->expires_at->isPast() => 'ended',
            $link->use_count > 0 => 'opened',
            default => 'sent',
        };
    }

    /** A time in the clinic's zone: "4:30 PM" today, "Tue 4:30 PM" another day. */
    private function clock(?CarbonInterface $at): ?string
    {
        $local = $at?->setTimezone($this->timezone());

        return $local?->format($local->isSameDay(now($this->timezone())) ? 'g:i A' : 'D g:i A');
    }

    /** The clinic's first location's time zone, for times shown in the list. */
    private function timezone(): string
    {
        return $this->timezone ??= Location::where('is_active', true)->orderBy('id')->value('timezone') ?? 'America/New_York';
    }

    private function requestRow(Appointment $visit): array
    {
        return [
            'ulid' => $visit->ulid,
            'kind' => 'request',
            'who' => $visit->patient->full_name,
            'what' => $visit->appointmentType->name.' · '.$visit->starts_at->setTimezone($visit->location->timezone)->format('D, M j g:i A'),
            'context' => $this->context()->forRequest($visit),
            'auto_approved' => $visit->auto_approved_because?->label(),
            'status_label' => in_array($visit->status, [AppointmentStatus::Requested, AppointmentStatus::Confirmed], true) ? null : $visit->status->label(),
            'priority' => 'normal',
            'waiting_minutes' => (int) $visit->created_at->diffInMinutes(now()),
            'due_in_minutes' => $visit->hold_expires_at ? (int) now()->diffInMinutes($visit->hold_expires_at, false) : null,
            'claimed_by' => null,
            'is_mine' => false,
            'is_done' => false,
            'who_is_unverified' => false,
            'texted' => null,
            'is_waiting' => false,
            'retry_at' => null,
            'contacts' => 0,
            'tries' => 0,
        ];
    }
}
