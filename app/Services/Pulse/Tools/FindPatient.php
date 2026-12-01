<?php

namespace App\Services\Pulse\Tools;

use App\Models\AgentConversation;
use App\Models\Patient;

/** Whether the calling number is on file: a count only. Who it is waits for verify_identity. */
class FindPatient extends Tool
{
    public function description(): string
    {
        return 'Whether the number calling is on file, and for how many patients. It never says who: ask for their name and date of birth and call verify_identity.';
    }

    public function handle(AgentConversation $conversation, array $input): array
    {
        $count = $conversation->caller_phone_hash
            ? Patient::whereHas('phones', fn ($q) => $q->where('number_hash', $conversation->caller_phone_hash))->count()
            : 0;

        return ['known_number' => $count > 0, 'patients_on_number' => $count];
    }
}
