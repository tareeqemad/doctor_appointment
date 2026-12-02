<?php

namespace App\Services\Pulse\Tools;

use App\Enums\AppointmentStatus;
use App\Http\Resources\Agent\VisitResource;
use App\Models\AgentConversation;

/** The verified caller's upcoming visits (booked or waiting for the clinic). */
class ListVisits extends Tool
{
    use KnowsTheCaller;

    /** A caller has at most this many shown; more is a question for the front desk. */
    private const LIMIT = 10;

    public function description(): string
    {
        return "The verified caller's upcoming visits, soonest first. Needs verify_identity first (and check_code when it said code_required).";
    }

    public function handle(AgentConversation $conversation, array $input): array
    {
        $visits = $this->confirmedPatient($conversation)->sessions()   // theirs, and those with a partner or family
            ->with('appointmentType', 'provider', 'location')
            ->whereIn('status', AppointmentStatus::stillToCome())
            ->where('appointments.starts_at', '>', now())
            ->orderBy('appointments.starts_at')
            ->limit(self::LIMIT)
            ->get();

        return ['visits' => VisitResource::collection($visits)->resolve()];
    }
}
