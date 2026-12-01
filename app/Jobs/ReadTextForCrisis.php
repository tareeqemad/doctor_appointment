<?php

namespace App\Jobs;

use App\Actions\Agent\ReadTextForCrisis as ReadText;
use App\Models\PatientMessage;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** A patient's text in the inbox is read for a crisis, off the provider's webhook. Ids only; retried if the model is busy. */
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

    public function handle(TenantContext $tenant, ReadText $read): void
    {
        $tenant->enter($this->organizationId);

        $text = PatientMessage::with('task')->find($this->messageId);
        if ($text !== null) {
            $read->handle($text);
        }
    }
}
