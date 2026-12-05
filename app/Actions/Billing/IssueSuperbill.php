<?php

namespace App\Actions\Billing;

use App\Models\Patient;
use App\Models\PatientDiagnosis;
use App\Models\Provider;
use App\Models\Superbill;
use App\Models\SuperbillDiagnosis;
use App\Models\SuperbillLine;
use App\Models\SuperbillLineDiagnosis;
use App\Models\SuperbillLineModifier;
use App\Support\Billing\SuperbillDraft;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Issues a superbill for a client's sessions with one provider: only sessions it may name (held, coded, on no
 * other issued superbill), nothing missing, and everything it prints frozen in its snapshot. The database
 * numbers it and refuses any later change except sharing or voiding.
 */
class IssueSuperbill
{
    public function __construct(private PointDiagnoses $pointDiagnoses) {}

    /**
     * @param  list<string>  $sessionUlids
     * @param  array<string, array{place_of_service?: string, modifiers?: ?string, paid_cents?: int}>  $changes  per line (SuperbillDraft::lineKey: session and code)
     */
    public function handle(Patient $patient, Provider $provider, array $sessionUlids, array $changes = [], string $issuedBy = 'staff'): Superbill
    {
        return DB::transaction(function () use ($patient, $provider, $sessionUlids, $changes, $issuedBy) {
            $sessions = SuperbillDraft::eligibleSessions($patient)->where('provider_id', $provider->id)->whereIn('ulid', $sessionUlids)->with('location')->lockForUpdate()->get();
            if ($sessions->count() !== count(array_unique($sessionUlids))) {
                throw ValidationException::withMessages(['sessions' => 'A session can\'t go on this superbill: it isn\'t held yet, has no code, or is already on one.']);
            }
            $sessions->each(fn ($session) => $this->pointDiagnoses->handle($session));

            $draft = new SuperbillDraft($patient, $provider, $sessions, $changes);
            if ($draft->missing() !== []) {
                throw ValidationException::withMessages(['sessions' => 'Still missing: '.implode(' ', $draft->missing())]);
            }

            $superbill = Superbill::create([
                'organization_id' => $patient->organization_id,
                'patient_id' => $patient->id,
                'provider_id' => $provider->id,
                'starts_on' => $draft->startsOn(),
                'ends_on' => $draft->endsOn(),
                'total_fee_cents' => $draft->totalFeeCents(),
                'total_paid_cents' => $draft->totalPaidCents(),
                'issued_by_type' => $issuedBy,
                'snapshot' => $draft->snapshot(),
            ]);

            $organizationId = $patient->organization_id;
            // A to L: each diagnosis the lines point at, in the order they first name them
            $listed = $draft->diagnoses()->values()->mapWithKeys(fn (PatientDiagnosis $diagnosis, int $index) => [$diagnosis->id => SuperbillDiagnosis::create([
                'organization_id' => $organizationId, 'superbill_id' => $superbill->id, 'patient_diagnosis_id' => $diagnosis->id, 'position' => $index + 1,
            ])]);

            foreach ($draft->lines() as $line) {
                $billed = SuperbillLine::create([
                    'organization_id' => $organizationId,
                    'superbill_id' => $superbill->id,
                    'appointment_id' => $line['appointment']->id,
                    'service_on' => $line['service_on'],
                    'place_of_service' => $line['place_of_service'],
                    'procedure_code' => $line['procedure_code'],
                    'units' => $line['units'],
                    'minutes' => $line['minutes'],
                    'fee_cents' => $line['fee_cents'],
                    'paid_cents' => $line['paid_cents'],
                ]);
                foreach (array_values(array_filter(explode(',', (string) $line['modifiers']))) as $index => $modifier) {
                    SuperbillLineModifier::create(['organization_id' => $organizationId, 'superbill_line_id' => $billed->id, 'position' => $index + 1, 'modifier' => $modifier]);
                }
                foreach ($line['diagnoses']->values() as $index => $diagnosis) {
                    SuperbillLineDiagnosis::create([
                        'organization_id' => $organizationId, 'superbill_id' => $superbill->id, 'superbill_line_id' => $billed->id,
                        'superbill_diagnosis_id' => $listed[$diagnosis->id]->id, 'position' => $index + 1,
                    ]);
                }
            }

            return $superbill->refresh();
        });
    }
}
