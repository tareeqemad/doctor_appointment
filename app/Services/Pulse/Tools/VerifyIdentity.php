<?php

namespace App\Services\Pulse\Tools;

use App\Actions\Identity\SendVerificationCode;
use App\Models\AgentConversation;
use App\Models\OrganizationSettings;
use App\Models\Patient;
use App\Services\CallerRisk;
use App\Services\Pulse\Schema\Param;
use App\Services\Pulse\ToolDenied;
use Illuminate\Support\Str;

/**
 * Name and date of birth must match exactly one chart (one on the calling number first). Three wrong
 * answers lock it for the conversation. A parent may call for their child under 18: they give the
 * child's name and date of birth, and the result says whether the number calling is a guardian's on file. The name the caller gave is kept either way (not verified),
 * so the front desk knows who to ask for if this ends in a callback.
 */
class VerifyIdentity extends Tool
{
    public const MAX_ATTEMPTS = 3;

    public function __construct(private CallerRisk $risk, private SendVerificationCode $sendCode) {}

    public function description(): string
    {
        return 'Check who is calling by first name, last name and date of birth. Until it returns verified, say nothing about any patient or visit. A parent or guardian calling for a client under 18 gives the client\'s details: under_18 and caller_is_guardian say so; speak about a client under 18 only with them or a guardian. If it says code_required, use send_code and check_code before list_visits, cancel or reschedule. After 3 wrong tries, offer a callback (handoff, reason identity_failed).';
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
            ->when($conversation->caller_phone_hash, fn ($q) => $q->orderByRaw('EXISTS (SELECT 1 FROM patient_phones p WHERE p.patient_id = patients.id AND p.number_hash = ?) OR EXISTS (SELECT 1 FROM patient_contacts c WHERE c.patient_id = patients.id AND c.is_guardian AND c.phone_hash = ?) DESC', [$conversation->caller_phone_hash, $conversation->caller_phone_hash]))
            ->limit(2)
            ->get();

        $patient = $matches->count() === 1 ? $matches->first() : null;
        $signals = $patient ? $this->risk->forCall($conversation, $patient) : null;
        $conversation->identityVerifications()->create(['patient_id' => $patient?->id, 'method' => 'name_and_dob', 'is_successful' => $patient !== null, 'risk_signals' => $signals]);

        if ($patient === null) {
            return ['verified' => false, 'attempts_left' => self::MAX_ATTEMPTS - $failures - 1];
        }

        $conversation->update(['patient_id' => $patient->id]);
        $codeRequired = OrganizationSettings::current()->identity_check->needsCode($signals !== []);

        return [
            'verified' => true,
            'first_name' => $patient->preferred_name ?: $patient->first_name,
            'under_18' => $patient->isMinor(),
            'caller_is_guardian' => $patient->guardianOnNumber($conversation->caller_phone_hash) !== null,
            // before their visits can be read or changed: send_code, then check_code (no textable phone on the chart: offer a callback)
            'code_required' => $codeRequired,
            'can_text_code' => $codeRequired ? $this->sendCode->canSend($patient, $conversation) : null,
        ];
    }
}
