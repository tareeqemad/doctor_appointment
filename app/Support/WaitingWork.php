<?php

namespace App\Support;

use App\Enums\TaskPriority;
use App\Enums\TaskType;
use App\Models\Appointment;
use App\Models\ClinicSettings;
use App\Models\Task;
use App\Models\User;

/**
 * What is waiting for this person right now: the counts behind the sidebar badges and the
 * dashboard's "Needs you" strip (one source, so they always agree). Only what they may act on:
 * the inbox with tasks.work, their own notes due with notes.write.
 */
class WaitingWork
{
    /** @var array{urgent: int, callbacks: int, approvals: int, notes: int}|null */
    private ?array $counts = null;

    public function __construct(private User $user) {}

    /** @return array{urgent: int, callbacks: int, approvals: int, notes: int} */
    public function counts(): array
    {
        return $this->counts ??= [
            ...$this->inbox(),
            'notes' => $this->notesDue(),
        ];
    }

    /**
     * The sidebar badges by menu key (config/navigation.php 'count'), and whether one is urgent.
     *
     * @return array<string, array{count: int, urgent: bool}>
     */
    public function badges(): array
    {
        $counts = $this->counts();

        return [
            'inbox' => ['count' => $counts['urgent'] + $counts['callbacks'] + $counts['approvals'], 'urgent' => $counts['urgent'] > 0],
            'notes' => ['count' => $counts['notes'], 'urgent' => false],
        ];
    }

    /** @return array{urgent: int, callbacks: int, approvals: int} */
    private function inbox(): array
    {
        if ($this->user->cannot('tasks.work')) {
            return ['urgent' => 0, 'callbacks' => 0, 'approvals' => 0];
        }

        $open = Task::query()->open()
            ->selectRaw('COUNT(*) FILTER (WHERE priority = ?) AS urgent', [TaskPriority::Stat->value])
            ->selectRaw('COUNT(*) FILTER (WHERE priority <> ? AND task_type <> ?) AS callbacks', [TaskPriority::Stat->value, TaskType::BookingApproval->value])
            ->selectRaw('COUNT(*) FILTER (WHERE task_type = ?) AS approvals', [TaskType::BookingApproval->value])
            ->toBase()
            ->first();

        return ['urgent' => (int) $open->urgent, 'callbacks' => (int) $open->callbacks, 'approvals' => (int) $open->approvals];
    }

    /** The notes this person owes as a provider (an admin without a provider owes none). */
    private function notesDue(): int
    {
        $provider = $this->user->provider;
        if (! $provider || $this->user->cannot('notes.write')) {
            return 0;
        }

        return Appointment::query()->needsNote(ClinicSettings::current()->notes_from)->where('provider_id', $provider->id)->count();
    }
}
