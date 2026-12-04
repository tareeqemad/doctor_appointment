<?php

namespace App\Actions\Messages;

use App\Enums\Channel;
use App\Enums\ConsentPurpose;
use App\Enums\ConsentSource;
use App\Enums\ConsentType;
use App\Models\Patient;
use App\Models\PatientEmail;
use App\Support\BlindIndex;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A client told the clinic they agree to its emails (after hearing what they are: DISCLOSURE), or that
 * they don't want them any more. Agreeing names the address (one on file, or a new one, then made their
 * main), and whether email should come instead of texts. Each choice is kept, with who recorded it and
 * when; every address saved one by one, so each change is in the audit trail.
 */
class ChangeEmailConsent
{
    /** The wording the client agrees to: shown to staff to read or show them, and kept with the consent by its version. */
    public const DISCLOSURE = 'Appointment emails from the clinic (confirmations, reminders, changes, forms to fill in) are not encrypted: '
        .'anyone who can read your email could see them. They hold only the day and time and a private link. You can stop them at any time.';

    public const DISCLOSURE_VERSION = 'email-staff-2026-12';

    public function agree(Patient $patient, string $email, bool $insteadOfTexts, ConsentSource $source = ConsentSource::Staff): PatientEmail
    {
        return DB::transaction(function () use ($patient, $email, $insteadOfTexts, $source) {
            $email = Str::lower(trim($email));
            $address = $patient->emails()->where('email_hash', BlindIndex::email($email, $patient->organization_id))->first()
                ?? $patient->emails()->create(['email' => $email, 'is_primary' => ! $patient->emails()->exists()]);
            $address->update(['can_receive_email' => true]);

            $this->record($patient, true, $source);
            if ($insteadOfTexts) {
                $patient->update(['preferred_contact_channel' => Channel::Email]);
            }

            return $address;
        });
    }

    public function stop(Patient $patient, ConsentSource $source = ConsentSource::Staff): void
    {
        DB::transaction(function () use ($patient, $source) {
            $patient->emails()->where('can_receive_email', true)->get()->each(fn (PatientEmail $address) => $address->update(['can_receive_email' => false]));
            $this->record($patient, false, $source);
            if ($patient->preferred_contact_channel === Channel::Email) {
                $patient->update(['preferred_contact_channel' => null]);
            }
        });
    }

    private function record(Patient $patient, bool $agrees, ConsentSource $source): void
    {
        $patient->consents()->create([
            'consent_type' => ConsentType::Email,
            'purpose' => ConsentPurpose::Appointment,
            'is_granted' => $agrees,
            'disclosure_version' => $agrees ? self::DISCLOSURE_VERSION : null,
            'source' => $source,
            'decided_at' => now(),
        ]);
    }
}
