<?php

namespace App\Support\Billing;

use App\Enums\AppointmentStatus;
use App\Enums\Attendance;
use App\Enums\PatientPaymentStatus;
use App\Enums\SuperbillPayTo;
use App\Enums\SuperbillShows;
use App\Enums\SuperbillStatus;
use App\Enums\VisitMode;
use App\Models\Appointment;
use App\Models\AppointmentProcedure;
use App\Models\InsurancePolicy;
use App\Models\Location;
use App\Models\Organization;
use App\Models\OrganizationSettings;
use App\Models\Patient;
use App\Models\PatientAddress;
use App\Models\PatientDiagnosis;
use App\Models\Provider;
use App\Models\ProviderLicense;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * A superbill before it is issued: a client's sessions with one provider, what each is billed as (place of
 * service, modifiers, the diagnoses that day, fee, paid), and what is still missing for an insurer to accept
 * it. The preview (PrepareSuperbill) and the issue (IssueSuperbill) read the same draft, so what was shown
 * is what is issued; the snapshot it gives is everything the PDF prints.
 */
class SuperbillDraft
{
    /** Diagnoses a superbill can list: A to L, as on a claim form. */
    public const MAX_DIAGNOSES = 12;

    /** Pointers per session, as on a claim line. */
    public const MAX_POINTERS = 4;

    private const LETTERS = 'ABCDEFGHIJKL';

    private ?Collection $lines = null;

    /**
     * @param  Collection<int, Appointment>  $sessions
     * @param  array<string, array{place_of_service?: string, modifiers?: ?string, paid_cents?: int}>  $changes  per line key (self::lineKey)
     */
    public function __construct(
        public readonly Patient $patient,
        public readonly Provider $provider,
        public readonly Collection $sessions,
        private readonly array $changes = [],
    ) {}

    /**
     * Sessions a superbill can name for this client: held (completed, and they attended), billed as at least
     * one code with every code's fee set, and on no issued superbill yet (a voided one frees them).
     *
     * @return Builder<Appointment>
     */
    public static function eligibleSessions(Patient $patient): Builder
    {
        return Appointment::query()
            ->whereHas('attendees', fn (Builder $attendee) => $attendee->where('patient_id', $patient->id)->where('attendance', Attendance::Attended))
            ->where('status', AppointmentStatus::Completed)
            ->whereHas('procedures')
            ->whereDoesntHave('procedures', fn (Builder $procedure) => $procedure->whereNull('fee_cents'))
            ->whereDoesntHave('superbillLines', fn (Builder $line) => $line->whereHas('superbill', fn (Builder $bill) => $bill->where('status', SuperbillStatus::Issued)));
    }

    /** How the screen and the request name one line: its session and its code (a code is billed once per session). */
    public static function lineKey(Appointment $session, string $procedureCode): string
    {
        return "{$session->ulid}-{$procedureCode}";
    }

    /**
     * Each code as it will be billed, by date and then each session's main code first, with the letters of the
     * superbill's diagnoses it points at. What a session's client paid is spread over its codes in that order.
     *
     * @return Collection<int, array{key: string, appointment: Appointment, service_on: string, place_of_service: string, procedure_code: string, modifiers: ?string, diagnoses: Collection<int, PatientDiagnosis>, pointers: string, units: int, minutes: ?int, fee_cents: int, paid_cents: int}>
     */
    public function lines(): Collection
    {
        if ($this->lines !== null) {
            return $this->lines;
        }

        $settings = OrganizationSettings::for($this->patient->organization_id);
        $sessions = $this->sessions->sortBy('starts_at')->values();
        $sessions->load('procedures');
        $paid = $this->patient->payments()->where('status', PatientPaymentStatus::Succeeded)->whereIn('appointment_id', $sessions->modelKeys())
            ->groupBy('appointment_id')->selectRaw('appointment_id, sum(amount_cents) AS paid_cents')->pluck('paid_cents', 'appointment_id');

        $lines = $sessions->flatMap(function (Appointment $session) use ($settings, $paid) {
            $isVideo = $session->visit_mode === VisitMode::Telehealth;
            // this client's own diagnoses that day (a couple's session also holds the partner's)
            $diagnoses = $session->billedDiagnoses()->where('patient_id', $this->patient->id)->take(self::MAX_POINTERS)->values();
            $unspread = (int) ($paid[$session->id] ?? 0);

            return $session->procedures->map(function (AppointmentProcedure $procedure) use ($session, $settings, $isVideo, $diagnoses, &$unspread) {
                $key = self::lineKey($session, $procedure->procedure_code);
                $change = $this->changes[$key] ?? [];
                $spread = min($procedure->fee_cents, $unspread);
                $unspread -= $spread;

                return [
                    'key' => $key,
                    'appointment' => $session,
                    'service_on' => $session->localStart()->toDateString(),
                    'place_of_service' => $change['place_of_service'] ?? ($isVideo ? $settings->telehealth_place_of_service : '11'),
                    'procedure_code' => $procedure->procedure_code,
                    'modifiers' => array_key_exists('modifiers', $change) ? $change['modifiers'] : ($isVideo ? '95' : null),
                    'diagnoses' => $diagnoses,
                    'units' => $procedure->units,
                    // the session's length goes with its main code (an add-on is not timed by it)
                    'minutes' => $procedure->position === 1 ? (int) $session->starts_at->diffInMinutes($session->ends_at) : null,
                    'fee_cents' => $procedure->fee_cents,
                    'paid_cents' => min($procedure->fee_cents, $change['paid_cents'] ?? $spread),
                ];
            });
        })->values();

        $letters = $this->letterFor($lines);

        return $this->lines = $lines->map(fn (array $line) => $line + [
            'pointers' => $line['diagnoses']->map(fn (PatientDiagnosis $diagnosis) => $letters[$diagnosis->id] ?? '')->implode(''),
        ]);
    }

    /**
     * The superbill's diagnoses, A first: in the order the sessions name them (each session's primary first).
     *
     * @return Collection<int, PatientDiagnosis>
     */
    public function diagnoses(): Collection
    {
        return $this->lines()->pluck('diagnoses')->flatten()->unique('id')->values();
    }

    /**
     * What stops an insurer from accepting it, in words staff can act on. Empty: it can be issued.
     *
     * @return list<string>
     */
    public function missing(): array
    {
        $organization = Organization::query()->find($this->patient->organization_id);
        $supervisor = $this->supervisor();

        return array_values(array_filter([
            $this->sessions->isEmpty() ? 'Choose at least one session.' : null,
            blank($organization->ein) ? 'The clinic\'s tax id (EIN): Settings, Clinic profile.' : null,
            $this->practiceAddress() === null ? 'The clinic\'s billing address: Settings, Billing.' : null,
            blank($this->provider->npi) ? "{$this->provider->full_name}'s NPI: Providers." : null,
            $this->license($this->provider) === null ? "{$this->provider->full_name}'s license number: Providers." : null,
            $supervisor !== null && blank($supervisor->npi) ? "The supervisor {$supervisor->full_name}'s NPI: Providers." : null,
            $this->patient->date_of_birth === null ? 'The client\'s date of birth.' : null,
            $this->clientAddress() === null ? 'The client\'s home address.' : null,
            // once per session, not per code: a session's lines share its diagnoses
            ...$this->lines()->filter(fn (array $line) => $line['diagnoses']->isEmpty())->unique(fn (array $line) => $line['appointment']->id)
                ->map(fn (array $line) => 'A diagnosis for the session on '.$line['appointment']->localStart()->format('M j').' (diagnoses are seen by the client\'s clinicians).')->all(),
            $this->diagnoses()->count() > self::MAX_DIAGNOSES ? 'More than 12 diagnoses: make two superbills for shorter periods.' : null,
        ]));
    }

    /**
     * Everything the PDF prints, as it is now. Kept encrypted with the superbill, so it reads the same forever.
     *
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        $organization = Organization::query()->find($this->patient->organization_id);
        $settings = OrganizationSettings::for($this->patient->organization_id);
        $address = $this->practiceAddress();
        $lines = $this->lines();
        $supervisor = $this->supervisor();
        $shows = $this->provider->superbill_shows;
        $policy = $this->insurance();
        $clientAddress = $this->clientAddress();

        return [
            'practice' => [
                'name' => $organization->legal_name ?: $organization->name,
                'address' => $address['lines'] ?? [],
                'phone' => $address['phone'] ?? null,
                'email' => $settings->billing_email,
                'ein' => $organization->ein,
                'npi' => $organization->npi,
            ],
            'providers' => array_values(array_filter([
                $shows === SuperbillShows::Supervisor ? null : $this->providerDetails($this->provider, $supervisor === null ? 'Provider' : 'Rendering provider'),
                $supervisor === null || $shows === SuperbillShows::Self ? null : $this->providerDetails($supervisor, 'Supervising provider'),
            ])),
            'client' => [
                'name' => $this->patient->full_name,
                'date_of_birth' => $this->patient->date_of_birth?->format('m/d/Y'),
                'address' => $clientAddress ?? [],
                'phone' => phone_format($this->patient->primaryPhone?->number),
            ],
            'insurance' => $policy === null ? null : [
                'payer' => $policy->payer?->name,
                'member_number' => $policy->member_number,
                'group_number' => $policy->group_number,
            ],
            'diagnoses' => $this->diagnoses()->values()->map(fn (PatientDiagnosis $diagnosis, int $index) => [
                'letter' => self::LETTERS[$index],
                'code' => $diagnosis->diagnosisCode->code,
                'description' => $diagnosis->diagnosisCode->description,
            ])->all(),
            'lines' => $lines->map(fn (array $line) => [
                'date' => $line['appointment']->localStart()->format('m/d/Y'),
                'place_of_service' => $line['place_of_service'],
                'procedure_code' => $line['procedure_code'],
                'procedure' => constant_name('procedure_codes', $line['procedure_code']),
                'modifiers' => $line['modifiers'],
                'pointers' => $line['pointers'],
                'units' => $line['units'],
                'minutes' => $line['minutes'],
                'fee_cents' => $line['fee_cents'],
                'paid_cents' => $line['paid_cents'],
            ])->all(),
            'totals' => [
                'fee_cents' => $this->totalFeeCents(),
                'paid_cents' => $this->totalPaidCents(),
                'balance_cents' => $this->totalFeeCents() - $this->totalPaidCents(),
            ],
            'pay_to' => match ($settings->superbill_pay_to) {
                SuperbillPayTo::Practice => $organization->legal_name ?: $organization->name,
                SuperbillPayTo::Provider => $this->provider->full_name,
                SuperbillPayTo::None => null,
            },
            'footer' => $settings->superbill_footer,
            'signature' => $settings->superbill_signature ? [
                'name' => ($shows === SuperbillShows::Supervisor ? $supervisor : $this->provider)->display_name,
                'date' => now()->setTimezone($organization->timezone)->format('m/d/Y'),
            ] : null,
            'period' => [
                'starts_on' => $this->startsOn(),
                'ends_on' => $this->endsOn(),
            ],
        ];
    }

    public function totalFeeCents(): int
    {
        return (int) $this->lines()->sum('fee_cents');
    }

    public function totalPaidCents(): int
    {
        return (int) $this->lines()->sum('paid_cents');
    }

    public function startsOn(): ?string
    {
        return $this->lines()->min('service_on');
    }

    public function endsOn(): ?string
    {
        return $this->lines()->max('service_on');
    }

    /** The supervisor a superbill names, if the provider's setting asks for one. */
    private function supervisor(): ?Provider
    {
        return $this->provider->superbill_shows === SuperbillShows::Self ? null : $this->provider->supervisor;
    }

    /**
     * Gives each diagnosis its letter: in the order the sessions name them.
     *
     * @param  Collection<int, array<string, mixed>>  $lines
     * @return array<int, string> diagnosis id => letter
     */
    private function letterFor(Collection $lines): array
    {
        return $lines->pluck('diagnoses')->flatten()->unique('id')->values()->take(self::MAX_DIAGNOSES)
            ->mapWithKeys(fn (PatientDiagnosis $diagnosis, int $index) => [$diagnosis->id => self::LETTERS[$index]])->all();
    }

    /** @return array<string, mixed> */
    private function providerDetails(Provider $provider, string $role): array
    {
        $license = $this->license($provider);

        return [
            'role' => $role,
            'name' => $provider->display_name,
            'npi' => $provider->npi,
            'taxonomy' => $provider->taxonomy_code,
            'license' => $license === null ? null : "{$license->state} {$license->license_number}",
        ];
    }

    /** The provider's license in the practice's state, else any they hold with a number. */
    private function license(Provider $provider): ?ProviderLicense
    {
        $state = $this->practiceAddress()['state'] ?? null;

        return ProviderLicense::query()->where('provider_id', $provider->id)->whereNotNull('license_number')
            ->orderByRaw('state = ? DESC', [$state])->orderBy('state')->first();
    }

    /**
     * Where the practice bills from: the address in Settings, else its first location with a whole address.
     *
     * @return ?array{lines: list<string>, state: string, phone: ?string}
     */
    private function practiceAddress(): ?array
    {
        $settings = OrganizationSettings::for($this->patient->organization_id);
        if (filled($settings->billing_address_line1)) {
            return [
                'lines' => array_values(array_filter([$settings->billing_address_line1, $settings->billing_address_line2, "{$settings->billing_city}, {$settings->billing_state} {$settings->billing_postal_code}"])),
                'state' => $settings->billing_state,
                'phone' => Location::query()->where('is_active', true)->orderBy('id')->value('phone'),
            ];
        }

        $location = Location::query()->where('is_active', true)->whereNotNull('address_line1')->whereNotNull('city')->whereNotNull('state')->whereNotNull('postal_code')->orderBy('id')->first();

        return $location === null ? null : [
            'lines' => array_values(array_filter([$location->address_line1, $location->address_line2, "{$location->city}, {$location->state} {$location->postal_code}"])),
            'state' => $location->state,
            'phone' => $location->phone,
        ];
    }

    /** @return ?list<string> the client's primary (else current home) address, as printed */
    private function clientAddress(): ?array
    {
        $address = $this->patient->addresses()->whereNotNull('address_line1')->whereNotNull('city')
            ->where(fn (Builder $current) => $current->whereNull('ends_on')->orWhere('ends_on', '>=', now()->toDateString()))
            ->orderByDesc('is_primary')->orderBy('id')->first();

        return $address instanceof PatientAddress ? array_values(array_filter([$address->address_line1, $address->address_line2, trim("{$address->city}, {$address->state} {$address->postal_code}")])) : null;
    }

    /** The client's primary coverage in effect today, printed so the insurer finds the member. */
    private function insurance(): ?InsurancePolicy
    {
        return $this->patient->insurancePolicies()->with('payer')->where('coverage_order', 'primary')
            ->where(fn (Builder $current) => $current->whereNull('ends_on')->orWhere('ends_on', '>=', now()->toDateString()))
            ->first();
    }
}
