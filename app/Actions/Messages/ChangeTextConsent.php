<?php

namespace App\Actions\Messages;

use App\Enums\ConsentPurpose;
use App\Enums\ConsentSource;
use App\Enums\ConsentType;
use App\Models\PatientConsent;
use App\Models\PatientContact;
use App\Models\PatientMessage;
use App\Models\PatientPhone;
use Illuminate\Database\Eloquent\Collection;

/**
 * A patient texted STOP or START: the number stops or starts taking the clinic's texts on every chart
 * it is on (consent goes with the number: a family phone stops for all of them), and each patient's
 * choice is recorded with their text as the evidence. Or a client told staff (byStaff), for one number. Phones are saved one by one, so each change
 * is in the audit trail.
 */
class ChangeTextConsent
{
    /** The wording a patient agrees to by texting START: the confirmation ReceiveText sends. */
    public const START_DISCLOSURE = 'sms-start-2026-12';

    /** @param  Collection<int, PatientPhone>  $phones  every phone with that number, their patients loaded */
    public function handle(Collection $phones, PatientMessage $evidence, bool $takesTexts): void
    {
        foreach ($phones as $phone) {
            $phone->update(['can_receive_sms' => $takesTexts]);
        }
        foreach ($phones->unique('patient_id') as $phone) {
            $phone->patient->consents()->create([
                'organization_id' => $phone->organization_id,
                'consent_type' => ConsentType::Sms,
                'purpose' => ConsentPurpose::Appointment,
                'is_granted' => $takesTexts,
                'disclosure_version' => $takesTexts ? self::START_DISCLOSURE : null,
                'source' => ConsentSource::SmsReply,
                'decided_at' => now(),
                'evidence_patient_message_id' => $evidence->id,
            ]);
        }
    }

    /**
     * A guardian's number texted STOP or START: they stop or start getting the clinic's texts about the
     * client, on every chart they're a guardian on (saved one by one, so each change is in the audit trail).
     *
     * @param  Collection<int, PatientContact>  $guardians  every guardian with that number
     */
    public function guardians(Collection $guardians, bool $takesTexts): void
    {
        $guardians->each(fn (PatientContact $guardian) => $guardian->update(['texts_agreed_at' => $takesTexts ? ($guardian->texts_agreed_at ?? now()) : null]));
    }

    /** The wording staff read or show a client who agrees to texts: kept with the consent by its version. */
    public const STAFF_DISCLOSURE = 'Appointment texts from the clinic (confirmations, reminders, changes, forms to fill in) hold only the day and time and a private link. '
        .'Msg & data rates may apply. Reply STOP to stop them at any time, HELP for help.';

    public const STAFF_DISCLOSURE_VERSION = 'sms-staff-2026-12';

    /** A client told staff they agree to texts on this number, or no longer do (or said so themselves, on the portal): kept with who recorded it and when. */
    public function byStaff(PatientPhone $phone, bool $takesTexts, ConsentSource $source = ConsentSource::Staff): void
    {
        $phone->update(['can_receive_sms' => $takesTexts]);
        $phone->patient->consents()->create([
            'consent_type' => ConsentType::Sms,
            'purpose' => ConsentPurpose::Appointment,
            'is_granted' => $takesTexts,
            'disclosure_version' => $takesTexts ? self::STAFF_DISCLOSURE_VERSION : null,
            'source' => $source,
            'decided_at' => now(),
        ]);
    }

    /** The number's last word by text was STOP: nobody texts it until it says START. */
    public static function stoppedByText(string $numberHash): bool
    {
        $last = PatientConsent::query()
            ->where('consent_type', ConsentType::Sms)
            ->where('source', ConsentSource::SmsReply)
            ->whereHas('patient.phones', fn ($phones) => $phones->where('number_hash', $numberHash))
            ->latest('decided_at')
            ->latest('id')
            ->first();

        return $last !== null && ! $last->is_granted;
    }
}
