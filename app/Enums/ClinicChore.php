<?php

namespace App\Enums;

use App\Actions\Agent\PruneIdempotencyKeys;
use App\Actions\Appointments\AnswerOverdueRequests;
use App\Actions\Appointments\EscalateRequests;
use App\Actions\Appointments\ExpireHolds;
use App\Actions\Appointments\SendDueReminders;
use App\Actions\Billing\IssueMonthlySuperbills;
use App\Actions\Clients\QueueClientFollowUps;
use App\Actions\Clients\QueueComingOfAge;
use App\Actions\Email\WatchEmail;
use App\Actions\Messages\SendQueuedMessages;
use App\Actions\Payments\WatchPayments;
use App\Actions\Texting\WatchTexting;
use Illuminate\Console\Scheduling\Event;

/**
 * Work every clinic needs done on a schedule. Each run queues one job per clinic (RunClinicChore):
 * clinics run side by side, inside their own tenant, and one clinic's failure never holds up another.
 */
enum ClinicChore: string
{
    case SendReminders = 'send_reminders';
    case SendQueuedMessages = 'send_queued_messages';
    case ExpireHolds = 'expire_holds';
    case AnswerOverdueRequests = 'answer_overdue_requests';
    case EscalateRequests = 'escalate_requests';
    case PruneIdempotencyKeys = 'prune_idempotency_keys';
    case QueueClientFollowUps = 'queue_client_follow_ups';
    case CheckTexting = 'check_texting';
    case CheckEmail = 'check_email';
    case IssueMonthlySuperbills = 'issue_monthly_superbills';
    case CheckPayments = 'check_payments';
    case ComingOfAge = 'coming_of_age';

    /** The artisan command that queues it for every clinic. */
    public function command(): string
    {
        return match ($this) {
            self::SendReminders => 'appointments:send-reminders',
            self::SendQueuedMessages => 'messages:send-queued',
            self::ExpireHolds => 'appointments:expire-holds',
            self::AnswerOverdueRequests => 'appointments:answer-overdue-requests',
            self::EscalateRequests => 'appointments:escalate-requests',
            self::PruneIdempotencyKeys => 'api:prune-idempotency-keys',
            self::QueueClientFollowUps => 'clients:queue-follow-ups',
            self::CheckTexting => 'texting:check',
            self::CheckEmail => 'email:check',
            self::IssueMonthlySuperbills => 'superbills:issue-monthly',
            self::CheckPayments => 'payments:check',
            self::ComingOfAge => 'clients:coming-of-age',
        };
    }

    public function purpose(): string
    {
        return match ($this) {
            self::SendReminders => 'Text patients the reminders that are due',
            self::SendQueuedMessages => "Send the texts and emails that waited for each clinic's hours",
            self::ExpireHolds => 'Free the times Pulse held that were never confirmed',
            self::AnswerOverdueRequests => 'Answer the visit requests no one answered in time, as each clinic chose',
            self::EscalateRequests => 'Raise the visit requests about to run out of time, and tell the clinic',
            self::PruneIdempotencyKeys => 'Delete idempotency keys (and their stored answers) that have expired',
            self::QueueClientFollowUps => 'Put the clients due a follow-up in each clinic\'s inbox',
            self::CheckTexting => "Check each clinic's Twilio account: balance, registration, paused or back on",
            self::CheckEmail => "Sign in to each clinic's own mailbox: paused or back on",
            self::IssueMonthlySuperbills => "Make last month's superbills for clients who get one monthly, and share them when each clinic asks",
            self::CheckPayments => "Ask Stripe what each clinic's key may still do",
            self::ComingOfAge => 'Put the clients with a guardian who turned 18 in each clinic\'s inbox',
        };
    }

    /** How often it runs. */
    public function schedule(Event $event): Event
    {
        return match ($this) {
            self::SendReminders, self::EscalateRequests => $event->everyFiveMinutes(),
            self::SendQueuedMessages, self::ExpireHolds, self::AnswerOverdueRequests => $event->everyMinute(),
            self::PruneIdempotencyKeys => $event->dailyAt('03:17'),
            self::QueueClientFollowUps => $event->dailyAt('12:43'),   // UTC: early morning across the US, waiting when the desk opens
            self::CheckTexting => $event->hourlyAt(23),
            self::CheckEmail => $event->dailyAt('11:37'),   // UTC: before the desk opens across the US
            self::IssueMonthlySuperbills => $event->hourlyAt(41),   // each clinic's own day starts at its own midnight; sharing waits whole hours
            self::CheckPayments => $event->dailyAt('11:47'),
            self::ComingOfAge => $event->dailyAt('12:53'),   // UTC: after midnight across the US, waiting when the desk opens
        };
    }

    /** A suspended clinic still has its old keys cleaned up; it gets no texts or answers. */
    public function onlyActiveClinics(): bool
    {
        return $this !== self::PruneIdempotencyKeys;
    }

    /** Does the work for the current clinic; returns how many things it handled. */
    public function run(): int
    {
        return app(match ($this) {
            self::SendReminders => SendDueReminders::class,
            self::SendQueuedMessages => SendQueuedMessages::class,
            self::ExpireHolds => ExpireHolds::class,
            self::AnswerOverdueRequests => AnswerOverdueRequests::class,
            self::EscalateRequests => EscalateRequests::class,
            self::PruneIdempotencyKeys => PruneIdempotencyKeys::class,
            self::QueueClientFollowUps => QueueClientFollowUps::class,
            self::CheckTexting => WatchTexting::class,
            self::CheckEmail => WatchEmail::class,
            self::IssueMonthlySuperbills => IssueMonthlySuperbills::class,
            self::CheckPayments => WatchPayments::class,
            self::ComingOfAge => QueueComingOfAge::class,
        })->handle();
    }
}
