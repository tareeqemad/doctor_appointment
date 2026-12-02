<?php

namespace App\Actions\Appointments;

use App\Enums\TaskPriority;
use App\Enums\TaskType;
use App\Models\ClinicMessagingAccount;
use App\Models\ClinicSettings;
use App\Models\Organization;
use App\Models\Task;
use App\Services\SmsService;

/**
 * The current clinic's visit requests that will run out of time soon (request_alert_minutes): raised to
 * high priority in the inbox (once each, at any hour), and, when the clinic gave a number for it
 * (Settings → Booking), told to that number in one text saying how many: no names, no times, nothing
 * about a patient.
 *
 * Raising and texting are separate: a request raised at night is texted when the clinic's texting hours
 * start, if it's still waiting then (escalation_texted_at marks the ones told).
 */
class EscalateRequests
{
    public function __construct(private SmsService $sms) {}

    /** @return int requests raised */
    public function handle(): int
    {
        $settings = ClinicSettings::current();
        $raised = Task::query()
            ->where('task_type', TaskType::BookingApproval)
            ->open()
            ->whereNull('escalated_at')
            ->where('due_at', '<=', now()->addMinutes($settings->request_alert_minutes))
            ->update(['priority' => TaskPriority::High, 'escalated_at' => now(), 'updated_at' => now(), 'updated_by_user_id' => null]);

        $isTextingTime = $settings->nextTextingMoment(now())->lte(now());
        if ($settings->request_alert_phone !== null && $isTextingTime && ClinicMessagingAccount::canText(tenant_id())) {   // texting off: the inbox still shows them, raised
            $this->textTheClinic($settings);
        }

        return $raised;
    }

    /** One text about every raised request no one was told about yet, still waiting. */
    private function textTheClinic(ClinicSettings $settings): void
    {
        $untold = Task::query()
            ->where('task_type', TaskType::BookingApproval)
            ->open()
            ->whereNotNull('escalated_at')
            ->whereNull('escalation_texted_at');
        $count = (clone $untold)->count();
        if ($count === 0) {
            return;
        }
        $pastDue = (clone $untold)->where('due_at', '<', now())->count();

        $minutes = $settings->request_alert_minutes;
        $within = $minutes < 60 ? "{$minutes} minutes" : ($minutes === 60 ? 'the hour' : ($minutes / 60).' hours');
        $what = $count === 1 ? clinic_words(':a_visit request needs') : clinic_words("{$count} :visit requests need");
        $when = match (true) {
            $pastDue === 0 => "within {$within}",
            $pastDue === $count => 'now: past due',
            default => "soon: {$pastDue} past due",
        };

        $this->sms->send($settings->request_alert_phone, Organization::current()->name.": {$what} an answer {$when}. Open the inbox (Approvals).");
        $untold->update(['escalation_texted_at' => now(), 'updated_at' => now(), 'updated_by_user_id' => null]);
    }
}
