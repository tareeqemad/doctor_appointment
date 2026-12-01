<?php

namespace App\Jobs;

use App\Actions\Agent\TextWithPulse;
use App\Models\AgentConversation;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Pulse answers a text conversation, off the provider's webhook (the model takes seconds; the
 * provider waits for none). Carries ids only, never a patient's words. TextWithPulse hands the
 * patient to a person itself when anything fails, so the job never retries.
 */
class AnswerTextWithPulse implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** Seconds: a few model turns and tool runs. */
    public int $timeout = 300;

    public function __construct(public int $organizationId, public int $conversationId)
    {
        $this->afterCommit();
    }

    public function handle(TenantContext $tenant, TextWithPulse $textWithPulse): void
    {
        $tenant->enter($this->organizationId);

        $conversation = AgentConversation::find($this->conversationId);
        if ($conversation !== null) {
            $textWithPulse->answer($conversation);
        }
    }
}
