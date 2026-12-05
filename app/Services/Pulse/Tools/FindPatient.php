<?php

namespace App\Services\Pulse\Tools;

use App\Models\AgentConversation;
use App\Models\Patient;

/** Whether the calling number is on file (a client's own, or a guardian's of a client under 18): a count only. Who it is waits for verify_identity. */
class FindPatient extends Tool
{
    public function description(): string
    {
        return 'Whether the number calling is on file, and for how many patients (a parent\'s number counts for each child under 18 they are the guardian of). It never says who: ask for the patient\'s name and date of birth (a parent gives their child\'s) and call verify_identity.';
    }

    public function handle(AgentConversation $conversation, array $input): array
    {
        $count = $conversation->caller_phone_hash
            ? Patient::onNumber($conversation->caller_phone_hash)->count()
            : 0;

        return ['known_number' => $count > 0, 'patients_on_number' => $count];
    }
}
