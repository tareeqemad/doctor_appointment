<?php

namespace App\Jobs;

use App\Actions\Agent\TriageText;
use App\Models\PatientMessage;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** A patient's text waiting for a person is read for a crisis (TriageText), off the provider's webhook. Ids only; retried if the model is busy. */
class ReadTextForCrisis implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> seconds between tries */
    public array $backoff = [10, 30];

    public function __construct(public int $organizationId, public int $messageId)
    {
        $this->afterCommit();
    }

    public function handle(TenantContext $tenant, TriageText $triage): void
    {
        $tenant->enter($this->organizationId);

        $text = PatientMessage::with('task')->find($this->messageId);
        if ($text !== null) {
            $triage->handle($text);
        }
    }
}
