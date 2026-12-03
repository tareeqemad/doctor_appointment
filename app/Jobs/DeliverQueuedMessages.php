<?php

namespace App\Jobs;

use App\Actions\Messages\EmailPatient;
use App\Actions\Messages\MarkMessageFailed;
use App\Actions\Messages\TextPatient;
use App\Enums\Channel;
use App\Enums\MessageStatus;
use App\Models\PatientMessage;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Sends one batch of a clinic's messages that waited for its hours (SendQueuedMessages claimed them),
 * beside the other batches on other workers. Never retried, since a second try could text someone
 * twice: what a dead worker left unsent fails, and one that had to reach them becomes a call.
 */
class DeliverQueuedMessages implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** @param  list<int>  $messageIds */
    public function __construct(public int $organizationId, public array $messageIds) {}

    public function handle(TenantContext $tenant, TextPatient $textPatient, EmailPatient $emailPatient): void
    {
        $tenant->enter($this->organizationId);

        $this->unsent()->with('patient.phones', 'patient.emails', 'appointment', 'contact')->get()
            ->each(fn (PatientMessage $message) => $message->channel === Channel::Email ? $emailPatient->deliver($message) : $textPatient->deliver($message));
    }

    public function failed(?Throwable $exception): void
    {
        app(TenantContext::class)->enter($this->organizationId);

        $this->unsent()->with('patient')->get()->each(fn (PatientMessage $message) => app(MarkMessageFailed::class)->handle($message, 'it could not be sent'));
    }

    /** @return Builder<PatientMessage> */
    private function unsent(): Builder
    {
        return PatientMessage::whereKey($this->messageIds)->where('status', MessageStatus::Queued);
    }
}
