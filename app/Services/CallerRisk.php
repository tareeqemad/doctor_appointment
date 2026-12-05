<?php

namespace App\Services;

use App\Enums\Channel;
use App\Enums\RiskSignal;
use App\Enums\VerificationMethod;
use App\Models\AgentConversation;
use App\Models\IdentityVerification;
use App\Models\Patient;
use App\Models\Task;

/**
 * What about a call says "check harder" before a caller's visits are shown or changed. Name and date
 * of birth can be bought from a data breach and a caller ID can be spoofed, so a caller who answers
 * right is only identified; these signals decide (with the clinic's IdentityCheck setting) whether
 * they must also prove they hold the phone on the chart. Each signal alone is no proof of fraud:
 * families share phones and carriers drop the caller-ID check on some routes.
 */
class CallerRisk
{
    /** How far back other calls from the same number count. */
    public const LOOKBACK_HOURS = 24;

    /** Wrong name / birth date answers from one number (across calls) that make it risky. */
    public const WRONG_ANSWERS = 2;

    /** @return list<RiskSignal> for a caller who just answered name and date of birth as this patient */
    public function forCall(AgentConversation $conversation, Patient $patient): array
    {
        $number = $conversation->caller_phone_hash;
        $signals = [];

        if ($number === null || Patient::whereKey($patient->id)->onNumber($number)->doesntExist()) {
            $signals[] = RiskSignal::NumberNotOnChart;
        }
        if ($conversation->channel === Channel::Voice && $conversation->caller_attestation !== 'A') {
            $signals[] = RiskSignal::CallerIdUnverified;
        }
        if ($number !== null) {
            $fromThisNumber = fn () => IdentityVerification::query()
                ->where('created_at', '>=', now()->subHours(self::LOOKBACK_HOURS))
                ->whereHas('agentConversation', fn ($q) => $q->where('caller_phone_hash', $number));

            if ($fromThisNumber()->where('is_successful', true)->where('patient_id', '<>', $patient->id)->exists()) {
                $signals[] = RiskSignal::NumberUsedForOthers;
            }
            if ($fromThisNumber()->where('is_successful', false)->where('method', VerificationMethod::NameAndDob)->count() >= self::WRONG_ANSWERS) {
                $signals[] = RiskSignal::RecentWrongAnswers;
            }
        }

        return $signals;
    }

    /**
     * For the person calling back: what Pulse saw when the caller answered, and whether the number
     * to call back is on the linked chart.
     *
     * @return list<RiskSignal>
     */
    public function forCallback(Task $task): array
    {
        $task->loadMissing('patient', 'handoffs.conversation');
        $seen = IdentityVerification::query()
            ->whereIn('agent_conversation_id', $task->handoffs->pluck('agent_conversation_id'))
            ->where('is_successful', true)
            ->where('method', VerificationMethod::NameAndDob)
            ->get()
            ->flatMap(fn (IdentityVerification $check) => $check->risk_signals ?? []);

        if ($task->patient !== null && $task->callback_phone_hash !== null && Patient::whereKey($task->patient->id)->onNumber($task->callback_phone_hash)->doesntExist()) {
            $seen->push(RiskSignal::NumberNotOnChart);
        }

        return $seen->unique()->values()->all();
    }
}
