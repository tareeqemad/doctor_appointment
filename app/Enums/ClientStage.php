<?php

namespace App\Enums;

use App\Models\Patient;
use Illuminate\Database\Eloquent\Builder;

/**
 * Where a client is in their journey with the clinic (Clients → Journey). Never stored: read from their
 * visits each time, so it can't drift from what happened. A client is in at most one stage; an old
 * inquiry that never booked (over INQUIRY_DAYS) drops out of the pipeline.
 */
enum ClientStage: string
{
    case Inquiry = 'inquiry';
    case Booked = 'booked';
    case InCare = 'in_care';
    case FollowUp = 'follow_up';
    case Ended = 'ended';

    /** How long a client who reached out but never booked stays a "new inquiry". */
    public const INQUIRY_DAYS = 90;

    public function label(): string
    {
        return match ($this) {
            self::Inquiry => 'New inquiries',
            self::Booked => 'First visit booked',
            self::InCare => 'In care',
            self::FollowUp => 'Due a follow-up',
            self::Ended => 'Ended care',
        };
    }

    public function hint(): string
    {
        return match ($this) {
            self::Inquiry => 'Reached out in the last '.self::INQUIRY_DAYS.' days, nothing booked yet',
            self::Booked => 'Not seen yet, a first visit ahead',
            self::InCare => 'Seen, and booked ahead or seen lately',
            self::FollowUp => 'Seen before, nothing booked since the last session',
            self::Ended => 'Marked inactive on their chart',
        };
    }

    /**
     * The clients in this stage.
     *
     * @param  Builder<Patient>  $query
     * @param  int  $followUpDays  Settings → Booking: follow up after (0 = off: no one is "due")
     * @return Builder<Patient>
     */
    public function apply(Builder $query, int $followUpDays): Builder
    {
        $active = fn () => $query->where('status', PatientStatus::Active);

        return match ($this) {
            self::Inquiry => $active()->notSeenYet()->hasVisitAhead(false)->where('created_at', '>=', now()->subDays(self::INQUIRY_DAYS)),
            self::Booked => $active()->notSeenYet()->hasVisitAhead(),
            // seen, and not due a follow-up (measured: one anti-join beats an OR of subqueries at 30k clients)
            self::InCare => $active()->hasBeenSeen()->when($followUpDays > 0, fn (Builder $q) => $q->whereNotIn('id', Patient::query()->dueFollowUp($followUpDays)->select('id'))),
            self::FollowUp => $followUpDays > 0 ? $query->dueFollowUp($followUpDays) : $query->whereRaw('false'),
            self::Ended => $query->where('status', PatientStatus::Inactive),
        };
    }
}
