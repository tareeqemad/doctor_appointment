<?php

namespace App\Actions\Forms;

use App\Actions\Agent\AlertClinician;
use App\Enums\Actor;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Measure;
use App\Models\MeasureBand;
use App\Models\MeasureItem;
use App\Models\Organization;
use App\Models\PatientForm;
use App\Models\Task;
use App\Models\WorkQueue;
use App\Support\Database\ClinicalPkg;
use Illuminate\Support\Facades\DB;

/**
 * Scores a standard questionnaire the moment its form is completed (SaveFormAnswers, in the same
 * transaction): each answer's points as the measure publishes them, the total, and the band it falls in
 * now, kept with the score (ClinicalPkg::recordMeasureScore). Never typed by hand.
 *
 * A safety question answered above 0 (PHQ-9's 9th) asks for the client's provider at once: an urgent
 * task assigned to them (in the front desk's queue when they have no login), and, once it is saved, the
 * on-call text (AlertClinician), never only an email. Neither names the client or the answer.
 */
class ScoreMeasure
{
    public function __construct(private AlertClinician $alertClinician) {}

    public function handle(PatientForm $form): void
    {
        $measure = Measure::with('items.measure', 'choices', 'bands')->findOrFail($form->template->measure_id);
        $pointsFor = $measure->choices->pluck('points', 'label');
        $points = $measure->items->mapWithKeys(fn (MeasureItem $item) => [$item->id => (int) ($pointsFor[$form->answers[$item->fieldKey()] ?? null] ?? 0)]);
        $total = $points->sum();
        $band = $measure->bands->first(fn (MeasureBand $band) => $total >= $band->min_score && $total <= $band->max_score);
        $hasCriticalAnswer = $measure->items->contains(fn (MeasureItem $item) => $item->is_critical && $points[$item->id] > 0);

        ClinicalPkg::recordMeasureScore($form->id, $total, $band->level, $band->label, $hasCriticalAnswer);

        if ($hasCriticalAnswer) {
            $this->askForTheirProvider($form, $measure);
        }
    }

    private function askForTheirProvider(PatientForm $form, Measure $measure): void
    {
        $patient = $form->patient()->with('primaryProvider')->first();

        Task::create([
            'organization_id' => $form->organization_id,
            'task_type' => TaskType::MeasureAlert,
            'work_queue_id' => WorkQueue::frontDesk($form->organization_id)->id,
            'assigned_to_user_id' => $patient->primaryProvider?->user_id,
            'patient_id' => $patient->id,
            'title' => "Urgent: a {$measure->name} they filled in needs their clinician today",
            'status' => TaskStatus::Open,
            'priority' => TaskPriority::Stat,
            'due_at' => now(),
            'created_by_type' => Actor::PatientLink,
        ]);

        DB::afterCommit(function () use ($form, $measure) {
            $clinic = Organization::findOrFail($form->organization_id);
            $this->alertClinician->aboutAnswer($clinic, $measure->name, $clinic->timezone);
        });
    }
}
