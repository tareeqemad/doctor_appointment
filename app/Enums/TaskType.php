<?php

namespace App\Enums;

/** What a task asks a person to do. */
enum TaskType: string
{
    case AgentHandoff = 'agent_handoff';
    case BookingApproval = 'booking_approval';
    case Callback = 'callback';
    case WaitlistOffer = 'waitlist_offer';
    case FollowUpOutreach = 'follow_up_outreach';
    case ImportReview = 'import_review';
}
