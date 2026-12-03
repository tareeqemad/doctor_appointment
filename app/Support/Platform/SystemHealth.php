<?php

namespace App\Support\Platform;

use App\Enums\CheckState;
use App\Enums\ConnectionStatus;
use App\Enums\MessageStatus;
use App\Models\DataImport;
use App\Models\Organization;
use App\Models\OrganizationMessagingAccount;
use App\Models\PatientMessage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Whether the parts that work in the background are working, for the platform console: the scheduler
 * (it records each run), the queue worker (it records the heartbeat job the scheduler queues every
 * minute), how long work waits in the queue, jobs that failed, texts that didn't reach anyone, and
 * imports that stopped. Names and counts only: never a failed job's message (it can quote a patient's
 * details), never a text's words.
 */
final class SystemHealth
{
    public const SCHEDULER_RAN_AT = 'system:scheduler_ran_at';

    public const WORKER_RAN_AT = 'system:worker_ran_at';

    /** Both beat every minute: a few minutes without one means the part stopped. */
    private const STALE_AFTER_MINUTES = 3;

    /** Work waiting longer than this: the worker is down, or can't keep up. */
    private const WAITING_TOO_LONG_MINUTES = 5;

    private const FAILED_JOBS_SHOWN = 20;

    /** @return array<string, mixed> */
    public static function report(): array
    {
        $scheduler = self::beat(self::SCHEDULER_RAN_AT, 'Scheduler', 'Runs reminders, clinic chores and this heartbeat every minute.', 'Is `php artisan schedule:run` in cron (every minute)?');
        $worker = self::beat(self::WORKER_RAN_AT, 'Queue worker', 'Sends texts, checks and runs imports, does each clinic\'s chores.', 'Is `php artisan queue:work` running (under Supervisor)? After an update: `php artisan queue:restart`.');
        $queue = self::queue();
        $failedToday = DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count();
        $texts = self::failedTexts();
        $imports = self::stuckImports();
        $pausedTexting = OrganizationMessagingAccount::where('status', ConnectionStatus::Paused)->count();

        $checks = [
            $scheduler, $worker, $queue,
            ['name' => 'Failed jobs', 'about' => 'Background work that gave up.', 'state' => $failedToday ? CheckState::Warning : CheckState::Ok, 'detail' => "{$failedToday} in the last 24 hours", 'help' => 'Retry each once its cause is fixed, or remove it.'],
            ['name' => 'Texts', 'about' => 'Reminders and messages to clients.', 'state' => $texts->isNotEmpty() ? CheckState::Warning : CheckState::Ok, 'detail' => $texts->sum('count').' failed to send in the last 24 hours', 'help' => 'A carrier refusal, a number that can\'t take texts, or the texting provider itself.'],
            ['name' => 'Clinic texting', 'about' => "Each clinic's own Twilio account.", 'state' => $pausedTexting ? CheckState::Warning : CheckState::Ok, 'detail' => "{$pausedTexting} ".($pausedTexting === 1 ? 'clinic' : 'clinics').' paused', 'help' => 'Twilio stopped sending for them (a balance, a suspended account, a changed token). Their admins were emailed why; Clinics shows which.'],
            ['name' => 'Imports', 'about' => 'Clinics bringing their data from an old system.', 'state' => $imports->isNotEmpty() ? CheckState::Warning : CheckState::Ok, 'detail' => $imports->count().' stuck', 'help' => 'Stopped, or not moving for '.DataImport::STALLED_AFTER_MINUTES.' minutes: usually the queue worker.'],
        ];

        return [
            'state' => badge(CheckState::worst(...array_column($checks, 'state'))),
            'checks' => array_map(fn (array $check) => [...$check, 'state' => badge($check['state'])], $checks),
            'failed_jobs' => self::failedJobs(),
            'failed_texts' => $texts->values(),
            'stuck_imports' => $imports->values(),
        ];
    }

    /** @return array{name: string, state: CheckState, detail: string, help: string, about: string} */
    private static function beat(string $key, string $name, string $about, string $help): array
    {
        $at = ($value = Cache::get($key)) ? CarbonImmutable::parse($value) : null;

        return [
            'name' => $name,
            'about' => $about,
            'state' => $at !== null && $at->greaterThan(now()->subMinutes(self::STALE_AFTER_MINUTES)) ? CheckState::Ok : CheckState::Down,
            'detail' => $at ? 'Last ran '.$at->diffForHumans() : 'Has never run',
            'help' => $help,
        ];
    }

    /** @return array{name: string, state: CheckState, detail: string, help: string, about: string} work waiting for a worker */
    private static function queue(): array
    {
        $waiting = DB::table('jobs')->whereNull('reserved_at')->where('available_at', '<=', now()->getTimestamp());
        $count = (clone $waiting)->count();
        $oldest = (clone $waiting)->min('available_at');
        $waitedMinutes = $oldest ? intdiv(now()->getTimestamp() - $oldest, 60) : 0;

        return [
            'name' => 'Queue',
            'about' => 'Work waiting for a worker.',
            'state' => $waitedMinutes >= self::WAITING_TOO_LONG_MINUTES ? CheckState::Warning : CheckState::Ok,
            'detail' => $count ? "{$count} waiting, the oldest for ".($waitedMinutes ? "{$waitedMinutes} min" : 'under a minute') : 'Nothing waiting',
            'help' => 'Waiting long: the worker is down, or one worker can\'t keep up (run more).',
        ];
    }

    /** @return list<array{uuid: string, job: string, queue: string, error: string, failed_at: string}> what failed, by name only */
    private static function failedJobs(): array
    {
        return DB::table('failed_jobs')->latest('failed_at')->limit(self::FAILED_JOBS_SHOWN)->get()
            ->map(fn (object $job) => [
                'uuid' => $job->uuid,
                'job' => class_basename(json_decode($job->payload, true)['displayName'] ?? 'Unknown job'),
                'queue' => $job->queue,
                'error' => class_basename(Str::before($job->exception, ':')),   // the kind of error, not its message
                'failed_at' => CarbonImmutable::parse($job->failed_at)->diffForHumans(),
            ])->all();
    }

    /** @return Collection<int, array{clinic: string, ulid: string, count: int}> texts that failed in the last day, by clinic */
    private static function failedTexts(): Collection
    {
        $counts = PatientMessage::where('status', MessageStatus::Failed)->where('updated_at', '>=', now()->subDay())
            ->groupBy('organization_id')->selectRaw('organization_id, count(*) AS n')->pluck('n', 'organization_id');

        return self::byClinic($counts);
    }

    /** @return Collection<int, array{clinic: string, ulid: string, count: int}> */
    private static function stuckImports(): Collection
    {
        return self::byClinic(DataImport::stuck()->groupBy('organization_id')->selectRaw('organization_id, count(*) AS n')->pluck('n', 'organization_id'));
    }

    /**
     * @param  Collection<int, int>  $counts  by clinic id
     * @return Collection<int, array{clinic: string, ulid: string, count: int}>
     */
    private static function byClinic(Collection $counts): Collection
    {
        return Organization::whereIn('id', $counts->keys())->orderBy('name')->get(['id', 'ulid', 'name'])
            ->map(fn (Organization $clinic) => ['clinic' => $clinic->name, 'ulid' => $clinic->ulid, 'count' => (int) $counts[$clinic->id]]);
    }
}
