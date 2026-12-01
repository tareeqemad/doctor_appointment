<?php

namespace App\Enums;

/**
 * What "New patients only" checks before it books a visit at once (DecideApproval). Each check is
 * kept on the visit with its wording at that moment (appointments.approval_checks), so the inbox
 * shows why a request waits, or why the rules approved it.
 */
enum ApprovalCheck: string
{
    case ConfirmedCaller = 'confirmed_caller';
    case ActiveChart = 'active_chart';
    case SeenRecently = 'seen_recently';
    case NoRecentCrisis = 'no_recent_crisis';
    case UnderUpcomingLimit = 'under_upcoming_limit';

    /**
     * Whether failing it means a person must look at the patient (who they are, whether the clinic
     * knows them, a crisis), not just at the calendar. The clinic's "approve when no one answers"
     * never overrides one of these.
     */
    public function needsAPerson(): bool
    {
        return $this !== self::UnderUpcomingLimit;
    }
}
