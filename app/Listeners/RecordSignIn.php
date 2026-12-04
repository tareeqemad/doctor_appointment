<?php

namespace App\Listeners;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AuditAction;
use App\Models\PatientAccount;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;

/**
 * Every sign-in attempt goes in the audit trail: the ones that work, the ones that fail and the
 * lock-outs; and every sign-out. No clinic is chosen yet, so the lines have none. The email typed is kept (encrypted,
 * in `changes`) so an attack on an address that has no account still shows up.
 */
class RecordSignIn
{
    public function __construct(private RecordAuditEvent $recordAuditEvent) {}

    public function handle(Login $event): void
    {
        $this->recordAuditEvent->handle(AuditAction::Login, $event->user);
    }

    public function handleFailed(Failed $event): void
    {
        $this->recordAuditEvent->handle(AuditAction::LoginFailed, $event->user instanceof User || $event->user instanceof PatientAccount ? $event->user : null, [
            'email' => $event->credentials['email'] ?? null,
        ]);
    }

    public function handleLockout(Lockout $event): void
    {
        $this->recordAuditEvent->handle(AuditAction::Lockout, changes: ['email' => $event->request->input('email')]);
    }

    public function handleLogout(Logout $event): void
    {
        if ($event->user instanceof User || $event->user instanceof PatientAccount) {
            $this->recordAuditEvent->handle(AuditAction::Logout, $event->user);
        }
    }
}
