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
    case PortalIntake = 'portal_intake';
    case ComingOfAge = 'coming_of_age';
    case MeasureAlert = 'measure_alert';

    public function label(): string
    {
        return match ($this) {
            self::AgentHandoff => 'From Pulse',
            self::BookingApproval => 'Booking approval',
            self::Callback => 'Call back',
            self::WaitlistOffer => 'Waitlist offer',
            self::FollowUpOutreach => 'Follow-up',
            self::ImportReview => 'Import review',
            self::PortalIntake => 'From the portal',
            self::ComingOfAge => 'Turned 18',
            self::MeasureAlert => 'Questionnaire',
        };
    }
}
