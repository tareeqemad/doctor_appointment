<?php

namespace App\Services\Pulse\Tools;

use App\Enums\IdentityCheck;
use App\Models\AgentConversation;
use App\Models\Organization;
use App\Models\Patient;
use App\Services\CallerRisk;
use App\Services\Pulse\Schema\Param;
use App\Services\Pulse\ToolDenied;
use Illuminate\Support\Str;

/**
 * Name and date of birth must match exactly one chart (one on the calling number first). Three wrong
 * answers lock it for the conversation. The name the caller gave is kept either way (not verified),
 * so the front desk knows who to ask for if this ends in a callback.
 */
class VerifyIdentity extends Tool
{
    public const MAX_ATTEMPTS = 3;

    public function __construct(private CallerRisk $risk) {}

    public function description(): string
    {
        return 'Check who is calling by first name, last name and date of birth. Until it returns verified, say nothing about any patient or visit. If it says code_required, use send_code and check_code before list_visits, cancel or reschedule. After 3 wrong tries, offer a callback (handoff, reason identity_failed).';
    }

    public function parameters(): array
    {
        return [
            Param::string('first_name')->required()->max(100),
            Param::string('last_name')->required()->max(100),
            Param::date('date_of_birth')->required(),
        ];
    }

    public function changesData(): bool
    {
        return true;
    }

    public function handle(AgentConversation $conversation, array $input): array
    {
        $failures = $conversation->identityVerifications()->where('is_successful', false)->count();
        if ($failures >= self::MAX_ATTEMPTS) {
            throw new ToolDenied('identity_locked', 'Too many tries. Offer a callback from the clinic (handoff with reason identity_failed).');
        }

        $first = Str::lower(Str::squish($input['first_name']));
        $last = Str::lower(Str::squish($input['last_name']));
        $conversation->update(['caller_name' => Str::squish("{$input['first_name']} {$input['last_name']}")]);

        $matches = Patient::query()
            ->whereDate('date_of_birth', $input['date_of_birth'])
            ->whereRaw('lower(last_name) = ?', [$last])
            ->where(fn ($q) => $q->whereRaw('lower(first_name) = ?', [$first])->orWhereRaw('lower(preferred_name) = ?', [$first]))
            ->when($conversation->caller_phone_hash, fn ($q) => $q->orderByRaw('EXISTS (SELECT 1 FROM patient_phones p WHERE p.patient_id = patients.id AND p.number_hash = ?) DESC', [$conversation->caller_phone_hash]))
            ->limit(2)
            ->get();

        $patient = $matches->count() === 1 ? $matches->first() : null;
        $signals = $patient ? $this->risk->forCall($conversation, $patient) : null;
        $conversation->identityVerifications()->create(['patient_id' => $patient?->id, 'method' => 'name_and_dob', 'is_successful' => $patient !== null, 'risk_signals' => $signals]);

        if ($patient === null) {
            return ['verified' => false, 'attempts_left' => self::MAX_ATTEMPTS - $failures - 1];
        }

        $conversation->update(['patient_id' => $patient->id]);
        $codeRequired = IdentityCheck::from(Organization::current()->setting('identity_check'))->needsCode($signals !== []);

        return [
            'verified' => true,
            'first_name' => $patient->preferred_name ?: $patient->first_name,
            // before their visits can be read or changed: send_code, then check_code (no textable phone on the chart: offer a callback)
            'code_required' => $codeRequired,
            'can_text_code' => $codeRequired ? $patient->textablePhone() !== null : null,
        ];
    }
}
