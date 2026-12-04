<?php

namespace App\Actions\Portal;

use App\Enums\Actor;
use App\Enums\GrantStatus;
use App\Enums\TokenPurpose;
use App\Mail\PortalEmail;
use App\Models\OrganizationSettings;
use App\Models\Patient;
use App\Models\PatientAccessGrant;
use App\Services\Mail\ClinicMailbox;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Invites a client to the client portal: the address on their chart (the main one) gets an email from the
 * clinic with a private link to set up their account, good for INVITE_DAYS and once. Sent again, it's the
 * same invitation with a new link (the old one stops working). It needs no consent to emails: it is the
 * one email they asked for by giving the address, and it says nothing about their care.
 */
class InviteToPortal
{
    public const INVITE_DAYS = 7;

    public function __construct(private ClinicMailbox $mailbox) {}

    public function handle(Patient $patient): PatientAccessGrant
    {
        $email = $patient->emails()->orderByDesc('is_primary')->orderByDesc('id')->first()
            ?? throw ValidationException::withMessages(['portal' => 'Add their email first: the invitation goes there.']);

        [$grant, $token] = DB::transaction(function () use ($patient, $email) {
            $grant = PatientAccessGrant::where('patient_id', $patient->id)->live()->lockForUpdate()->first();
            if ($grant?->status === GrantStatus::Active) {
                throw ValidationException::withMessages(['portal' => 'They already use the portal.']);
            }

            $grant ??= new PatientAccessGrant(['patient_id' => $patient->id]);
            $grant->fill(['patient_email_id' => $email->id, 'invited_at' => now()])->save();
            $grant->invitations()->whereNull('revoked_at')->update(['revoked_at' => now()]);   // one link works at a time

            $token = Str::random(40);
            $grant->invitations()->create([
                'token_hash' => hash('sha256', $token),
                'purpose' => TokenPurpose::PortalInvite,
                'patient_id' => $patient->id,
                'scopes' => ['portal'],
                'max_uses' => 1,
                'created_by_type' => auth()->check() ? Actor::Staff : Actor::System,
                'expires_at' => now()->addDays(self::INVITE_DAYS),
            ]);

            return [$grant, $token];
        });

        $clinic = OrganizationSettings::for($patient->organization_id)->messageName();
        $this->mailbox->send($patient->organization_id, $email->email, new PortalEmail(
            heading: 'You\'re invited to our client portal',
            body: 'Set up your account to fill in your details and forms before your first session, and to see your upcoming sessions. The link works for '.self::INVITE_DAYS.' days.',
            actionLabel: 'Set up my account',
            actionUrl: route('portal.invite', $token),
            clinic: $clinic,
        ));

        return $grant;
    }
}
