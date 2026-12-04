<?php

namespace App\Actions\Portal;

use App\Actions\Messages\ChangeEmailConsent;
use App\Actions\Patients\SaveClient;
use App\Enums\Actor;
use App\Enums\ConsentSource;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Patient;
use App\Models\PatientAccessGrant;
use App\Models\Task;
use App\Models\WorkQueue;
use Illuminate\Support\Facades\DB;

/**
 * A client's own details from the portal, saved straight to their chart (SaveClient, every consent
 * recorded as given in the portal), and the front desk told: one open "from the portal" task per client
 * in its inbox, to look the chart over.
 */
class SavePortalDetails
{
    public function __construct(private SaveClient $saveClient, private ChangeEmailConsent $emailConsent) {}

    /** @param  array<string, mixed>  $details  as SavePortalDetailsRequest validated them */
    public function handle(PatientAccessGrant $grant, array $details): Patient
    {
        return DB::transaction(function () use ($grant, $details) {
            $patient = Patient::whereKey($grant->patient_id)->lockForUpdate()->firstOrFail();
            $isFirstTime = $patient->date_of_birth === null;

            $this->saveClient->handle($patient, $details, ConsentSource::Portal);

            // the address they were invited at is the one they read: emails there, or none
            $address = $grant->email()->first();
            $emailsNow = $patient->emails()->where('can_receive_email', true)->exists();
            if ($details['emails'] && $address !== null && ! $address->can_receive_email) {
                $this->emailConsent->agree($patient, $address->email, insteadOfTexts: false, source: ConsentSource::Portal);
            } elseif (! $details['emails'] && $emailsNow) {
                $this->emailConsent->stop($patient, ConsentSource::Portal);
            }

            $this->tellTheClinic($patient, $isFirstTime);

            return $patient;
        });
    }

    private function tellTheClinic(Patient $patient, bool $isFirstTime): void
    {
        $open = Task::where('patient_id', $patient->id)->where('task_type', TaskType::PortalIntake)->open()->exists();
        if ($open) {
            return;
        }

        Task::create([
            'organization_id' => $patient->organization_id,
            'task_type' => TaskType::PortalIntake,
            'work_queue_id' => WorkQueue::frontDesk($patient->organization_id)->id,
            'patient_id' => $patient->id,
            'title' => clinic_words($isFirstTime ? 'New :person gave their details in the portal: look the chart over' : 'Changed their details in the portal: look the chart over'),
            'status' => TaskStatus::Open,
            'priority' => TaskPriority::Normal,
            'due_at' => now()->addDay(),
            'created_by_type' => Actor::PatientLink,
        ]);
    }
}
