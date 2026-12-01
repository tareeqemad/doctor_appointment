<?php

namespace App\Services;

use App\Enums\PatientStatus;
use App\Models\Patient;
use App\Models\Task;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Who a caller might be, for a person at the front desk to confirm. A number is never an identity
 * (it can be spoofed, and families share phones), so nothing is linked automatically: this only
 * lists the charts that carry one of the caller's numbers (the one they called from, the one to call
 * back), those whose name matches what the caller said first.
 */
class CallerMatcher
{
    /** At most this many charts are suggested: a number shared by more is a household to look up by name. */
    public const MAX_CANDIDATES = 5;

    /**
     * @return Collection<int, array{patient: Patient, name_matches: bool, on: string}> on: 'callback' (the number to call back) or 'calling' (the one they called from)
     */
    public function candidates(Task $task): Collection
    {
        $task->loadMissing('handoffs.conversation');
        $numbers = $task->handoffs->pluck('conversation.caller_phone_hash')->filter()->mapWithKeys(fn (string $hash) => [$hash => 'calling']);
        if ($task->callback_phone_hash !== null) {
            $numbers->put($task->callback_phone_hash, 'callback');
        }
        if ($numbers->isEmpty()) {
            return collect();
        }

        $said = $this->nameParts($task->callerName());

        return Patient::query()
            ->with(['primaryPhone', 'phones' => fn ($q) => $q->whereIn('number_hash', $numbers->keys())])
            ->whereHas('phones', fn ($q) => $q->whereIn('number_hash', $numbers->keys()))
            ->where('status', '<>', PatientStatus::Deceased)
            ->when($said, fn ($q) => $q->orderByRaw(
                'CASE WHEN lower(last_name) = ? AND (lower(first_name) = ? OR lower(preferred_name) = ?) THEN 0 ELSE 1 END',
                [$said['last'], $said['first'], $said['first']],
            ))
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->limit(self::MAX_CANDIDATES)
            ->get()
            ->map(fn (Patient $patient) => [
                'patient' => $patient,
                'name_matches' => $said !== null && $this->sameName($patient, $said),
                'on' => $numbers[$patient->phones->first()->number_hash],
            ]);
    }

    /** @return array{first: string, last: string}|null */
    private function nameParts(?string $name): ?array
    {
        $words = Str::of((string) $name)->lower()->squish()->explode(' ')->filter()->values();

        return $words->count() >= 2 ? ['first' => $words->first(), 'last' => $words->last()] : null;
    }

    /** @param  array{first: string, last: string}  $said */
    private function sameName(Patient $patient, array $said): bool
    {
        return Str::lower($patient->last_name) === $said['last']
            && in_array($said['first'], array_filter([Str::lower($patient->first_name), Str::lower((string) $patient->preferred_name)]), true);
    }
}
