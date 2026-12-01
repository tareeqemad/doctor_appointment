<?php

namespace App\Actions\Appointments;

use App\Enums\TaskPriority;
use App\Enums\TaskType;
use App\Models\ClinicSettings;
use App\Models\Organization;
use App\Models\Task;
use App\Services\SmsService;

/**
 * The current clinic's visit requests that will run out of time soon (request_alert_minutes): raised to high
 * priority in the inbox (once each), and, when the clinic gave a number for it (Settings → Booking),
 * one text saying how many: no names, no times, nothing about a patient. Within the clinic's texting
 * hours only; the rest still show at the top of the inbox.
 */
class EscalateRequests
{
    public function __construct(private SmsService $sms) {}

    /** @return int requests raised */
    public function handle(): int
    {
        $settings = ClinicSettings::current();
        $soon = Task::query()
            ->where('task_type', TaskType::BookingApproval)
            ->open()
            ->whereNull('escalated_at')
            ->where('due_at', '<=', now()->addMinutes($settings->request_alert_minutes))
            ->get();
        if ($soon->isEmpty()) {
            return 0;
        }

        $soon->each->update(['priority' => TaskPriority::High, 'escalated_at' => now()]);

        $isTextingTime = $settings->nextTextingMoment(now())->lte(now());
        if ($settings->request_alert_phone !== null && $isTextingTime) {
            $count = $soon->count();
            $within = $settings->request_alert_minutes < 60 ? "{$settings->request_alert_minutes} minutes" : ($settings->request_alert_minutes === 60 ? 'the hour' : ($settings->request_alert_minutes / 60).' hours');
            $this->sms->send($settings->request_alert_phone, Organization::current()->name.': '.($count === 1 ? 'a visit request needs' : "{$count} visit requests need")
                ." an answer within {$within}. Open the inbox (Approvals).");
        }

        return $soon->count();
    }
}
