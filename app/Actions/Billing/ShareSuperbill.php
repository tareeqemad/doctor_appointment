<?php

namespace App\Actions\Billing;

use App\Enums\SuperbillStatus;
use App\Mail\PortalEmail;
use App\Models\OrganizationSettings;
use App\Models\PatientAccessGrant;
use App\Models\Superbill;
use App\Services\Mail\ClinicMailbox;
use Illuminate\Validation\ValidationException;

/**
 * Puts a superbill in the client's portal, and emails them that a document is waiting. The email says
 * nothing about their care: the superbill itself is only in the portal, behind their sign-in.
 */
class ShareSuperbill
{
    public function __construct(private ClinicMailbox $mailbox) {}

    public function handle(Superbill $superbill): Superbill
    {
        if ($superbill->status !== SuperbillStatus::Issued) {
            throw ValidationException::withMessages(['superbill' => 'A voided superbill can\'t be shared.']);
        }
        $grant = PatientAccessGrant::query()->with('email')->where('patient_id', $superbill->patient_id)->live()->first();
        if ($grant === null) {
            throw ValidationException::withMessages(['superbill' => 'This client isn\'t invited to the portal: invite them first, or download it and give it to them.']);
        }
        if ($superbill->shared_at !== null) {
            return $superbill;
        }

        $superbill->update(['shared_at' => now()]);

        $this->mailbox->send($superbill->organization_id, $grant->email->email, new PortalEmail(
            heading: 'A new document is in your portal',
            body: 'Sign in to your client portal to see it and download it.',
            actionLabel: 'Open my portal',
            actionUrl: route('portal.documents'),
            clinic: OrganizationSettings::for($superbill->organization_id)->messageName(),
        ));

        return $superbill;
    }
}
