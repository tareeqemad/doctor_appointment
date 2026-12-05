<?php

namespace App\Actions\Forms;

use App\Enums\PatientFormStatus;
use App\Enums\Signer;
use App\Models\PatientForm;
use App\Support\Forms\FormFields;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * A person's answers on their form (validated by SaveFormAnswersRequest). Saved on the way, it's started;
 * sent, it is done and sealed: signed (when it asks for a signature) with their typed name and drawn
 * signature, stamped with when and from where, and its seal (FormFields::seal) proves it unchanged since.
 * A standard questionnaire is scored as it's sent (ScoreMeasure).
 */
class SaveFormAnswers
{
    public function __construct(private ScoreMeasure $scoreMeasure) {}

    /**
     * @param  array<string, mixed>  $answers
     * @param  array{name: string, signature: string, as?: ?Signer}|null  $signed
     */
    public function handle(PatientForm $form, array $answers, bool $final, ?array $signed, Request $from): PatientForm
    {
        return DB::transaction(function () use ($form, $answers, $final, $signed, $from) {
            $form = PatientForm::with('version', 'template')->whereKey($form->id)->lockForUpdate()->firstOrFail();
            abort_unless($form->status->isOpen(), 409);

            $form->fill([
                'answers' => FormFields::keep($form->version->fields, $answers),
                'status' => $final ? PatientFormStatus::Completed : PatientFormStatus::Started,
            ]);
            if ($final) {
                $form->fill([
                    'signed_name' => $signed['name'] ?? null,
                    'signature' => $signed['signature'] ?? null,
                    'signed_as' => $signed['as'] ?? null,
                    'completed_at' => now(),
                    'completed_from_ip' => $from->ip(),
                    'completed_user_agent' => mb_substr((string) $from->userAgent(), 0, 255),
                ]);
                $form->content_hash = FormFields::seal($form);
            }
            $form->save();
            if ($final && $form->template->isMeasure()) {
                $this->scoreMeasure->handle($form);
            }

            return $form;
        });
    }
}
