<?php

namespace App\Http\Controllers\Inbox;

use App\Enums\AppointmentStatus;
use App\Enums\HandoffReason;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Filters\InboxFilter;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Location;
use App\Models\Task;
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

    private ?string $timezone = null;

    public function index(Request $request): Response
    {
        $tab = array_key_exists((string) $request->query('tab'), self::TABS) ? $request->query('tab') : 'urgent';
        $filters = InboxFilter::current();

        $items = $tab === 'approvals'
            ? $this->requests($filters->values()['search'] ?? null)->simplePaginate(self::PER_PAGE)->through(fn (Appointment $visit) => $this->requestRow($visit))
            : $this->tasks($tab)->filter($filters)->simplePaginate(self::PER_PAGE)->through(fn (Task $task) => $this->taskRow($task));

        $oldestCrisis = $this->tasks('urgent')->reorder()->oldest()->value('created_at');

        return Inertia::render('inbox/Index', [
            'tab' => $tab,
            'items' => Inertia::scroll(fn () => $items)->matchOn('data.ulid'),
            'counts' => fn () => collect(self::TABS)->map(fn ($label, $key) => [
                'key' => $key,
                'label' => $label,
                'count' => $key === 'approvals' ? $this->requests(null)->count() : $this->tasks($key)->count(),
            ])->values(),
            'crisis' => fn () => $oldestCrisis ? ['count' => $this->tasks('urgent')->count(), 'oldest' => $oldestCrisis->diffForHumans(syntax: true)] : null,
            'filters' => $filters->values(),
            'reasons' => enum_options(HandoffReason::class),
            'assignedOptions' => collect(InboxFilter::ASSIGNED)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
        ]);
    }

    /** Filter form target: remember the filters, then show the inbox (Post/Redirect/Get). */
    public function filter(Request $request): RedirectResponse
    {
        InboxFilter::remember($request);

        return to_route('inbox', ['tab' => $request->query('tab')]);
    }

    /** @return Builder<Task> the tasks of a tab, most urgent and oldest due first */
    private function tasks(string $tab): Builder
    {
        $open = [TaskStatus::Open, TaskStatus::Claimed, TaskStatus::Waiting];

        return Task::query()
            ->with('patient', 'agentHandoff.escalationRule', 'claimedBy')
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
                ->orderByRaw("CASE priority WHEN 'stat' THEN 0 WHEN 'high' THEN 1 WHEN 'normal' THEN 2 ELSE 3 END")
                ->orderBy('due_at'))
            ->orderBy('id');
    }

    /** @return Builder<Appointment> visits waiting for approval, soonest first */
    private function requests(?string $search): Builder
    {
        return Appointment::query()
            ->with('patient', 'appointmentType', 'provider', 'location')
            ->where('status', AppointmentStatus::Requested)
            ->where('starts_at', '>', now())
            ->when($search, fn ($q, $term) => $q->whereHas('patient', fn ($p) => $p->whereLike('first_name', "%{$term}%")->orWhereLike('last_name', "%{$term}%")))
            ->orderBy('starts_at')
            ->orderBy('id');
    }

    /** One dense line: who, why, how long it waited, who has it. */
    private function taskRow(Task $task): array
    {
        return [
            'ulid' => $task->ulid,
            'kind' => 'task',
            'who' => $task->patient?->full_name ?? phone_format($task->callback_phone) ?? 'Unknown caller',
            // what they want, in Pulse's words; a crisis leads with the rule so it reads at a glance
            'what' => collect([$task->agentHandoff?->escalationRule?->name, $task->title])->filter()->implode(' · '),
            'priority' => $task->priority->value,
            'waiting_minutes' => (int) $task->created_at->diffInMinutes(now()),
            'due_in_minutes' => $task->due_at ? (int) now()->diffInMinutes($task->due_at, false) : null,
            'claimed_by' => $task->claimedBy ? mb_strtoupper(mb_substr($task->claimedBy->name, 0, 2)) : null,
            'is_mine' => $task->claimed_by_user_id === auth()->id(),
            'is_done' => $task->status === TaskStatus::Done,
            'is_waiting' => $task->status === TaskStatus::Waiting && $task->due_at?->isFuture(),
            'retry_at' => $task->status === TaskStatus::Waiting ? $task->due_at?->setTimezone($this->timezone())->format('g:i A') : null,
            'contacts' => $task->handoffs_count,
            'tries' => $task->attempts_count,
        ];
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
            'priority' => 'normal',
            'waiting_minutes' => (int) $visit->created_at->diffInMinutes(now()),
            'due_in_minutes' => $visit->hold_expires_at ? (int) now()->diffInMinutes($visit->hold_expires_at, false) : null,
            'claimed_by' => null,
            'is_mine' => false,
            'is_done' => false,
            'is_waiting' => false,
            'retry_at' => null,
            'contacts' => 0,
            'tries' => 0,
        ];
    }
}
