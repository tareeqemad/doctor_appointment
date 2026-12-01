<?php

namespace App\Listeners;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AuditAction;
use Illuminate\Auth\Events\Login;

/** Every sign-in goes in the audit trail. No clinic is chosen yet, so the line has none. */
class RecordSignIn
{
    public function __construct(private RecordAuditEvent $recordAuditEvent) {}

    public function handle(Login $event): void
    {
        $this->recordAuditEvent->handle(AuditAction::Login, $event->user);
    }
}
