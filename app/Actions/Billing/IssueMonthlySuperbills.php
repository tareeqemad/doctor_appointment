<?php

namespace App\Actions\Billing;

use App\Enums\Feature;
use App\Enums\SuperbillStatus;
use App\Models\Organization;
use App\Models\OrganizationSettings;
use App\Models\Patient;
use App\Models\Provider;
use App\Models\Superbill;
use App\Support\Billing\SuperbillDraft;
use App\Support\Database\CorePkg;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Every hour (ClinicChore::IssueMonthlySuperbills), for the current clinic:
 *
 * - from its day of the month on (Settings → Billing), a superbill for last month for each client marked
 *   "Monthly superbill", one per provider they saw, with every session held, coded and on no superbill yet.
 *   Made once a month: a voided one is not made again. A client with something missing gets none until
 *   it is fixed, and is tried again each hour until the month ends;
 * - the monthly ones made at least N hours ago go to the client's portal, when the clinic asks for that.
 *
 * Each superbill is issued as its provider (CorePkg::actAs): diagnoses of a sensitive specialty are seen
 * only by its clinicians, and the provider is the one whose sessions it bills.
 */
class IssueMonthlySuperbills
{
    /** Monthly superbills older than this are no longer shared by the run: staff do it by hand. */
    private const SHARE_WITHIN_DAYS = 31;

    public function __construct(private IssueSuperbill $issue, private ShareSuperbill $share) {}

    /** @return int superbills issued and shared */
    public function handle(): int
    {
        $settings = OrganizationSettings::current();
        $now = CarbonImmutable::now(Organization::current()->timezone);

        return $this->issueDue($settings, $now) + $this->shareDue($settings);
    }

    private function issueDue(OrganizationSettings $settings, CarbonImmutable $now): int
    {
        $day = $settings->superbill_monthly_day;
        if ($day === 0 || $now->day < min($day, $now->daysInMonth)) {
            return 0;
        }

        $thisMonth = $now->startOfMonth();
        $lastMonth = $thisMonth->subMonthNoOverflow();
        $issued = 0;

        Patient::query()->where('has_monthly_superbill', true)->chunkById(100, function (Collection $patients) use ($thisMonth, $lastMonth, &$issued) {
            foreach ($patients as $patient) {
                $sessions = SuperbillDraft::eligibleSessions($patient)
                    ->where('starts_at', '>=', $lastMonth->utc())->where('starts_at', '<', $thisMonth->utc())
                    ->get(['id', 'ulid', 'provider_id']);

                foreach ($sessions->groupBy('provider_id') as $providerId => $theirs) {
                    $madeThisMonth = Superbill::query()->where('patient_id', $patient->id)->where('provider_id', $providerId)
                        ->where('issued_by_type', 'system')->where('created_at', '>=', $thisMonth->utc())->exists();
                    if (! $madeThisMonth) {
                        $issued += (int) $this->issueAs(Provider::query()->findOrFail($providerId), $patient, $theirs->pluck('ulid')->all());
                    }
                }
            }
        });

        return $issued;
    }

    /** @param  list<string>  $sessionUlids */
    private function issueAs(Provider $provider, Patient $patient, array $sessionUlids): bool
    {
        try {
            DB::transaction(function () use ($provider, $patient, $sessionUlids) {
                CorePkg::actAs($provider->user_id, untilTransactionEnds: true);
                $this->issue->handle($patient, $provider, $sessionUlids, [], 'system');
            });

            return true;
        } catch (ValidationException) {
            return false;   // something is missing (shown when staff open a new superbill on the chart): tried again next hour
        }
    }

    private function shareDue(OrganizationSettings $settings): int
    {
        $hours = $settings->superbill_share_after_hours;
        if ($hours === null || ! clinic_has(Feature::ClientPortal)) {
            return 0;
        }

        $shared = 0;
        Superbill::query()->where('issued_by_type', 'system')->where('status', SuperbillStatus::Issued)->whereNull('shared_at')
            ->where('created_at', '<=', now()->subHours($hours))->where('created_at', '>=', now()->subDays(self::SHARE_WITHIN_DAYS))
            ->chunkById(100, function (Collection $superbills) use (&$shared) {
                foreach ($superbills as $superbill) {
                    try {
                        $this->share->handle($superbill);
                        $shared++;
                    } catch (ValidationException) {
                        // the client has no portal: staff give it to them
                    }
                }
            });

        return $shared;
    }
}
