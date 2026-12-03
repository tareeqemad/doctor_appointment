<?php

namespace App\Services;

use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use App\Enums\VisitMode;
use App\Models\AppointmentType;
use App\Models\Location;
use App\Models\Patient;
use App\Models\Provider;
use App\Models\SlotOffer;
use App\Models\Task;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Which open times to text a patient (TextOpenTimes): the first free time on each of the next days,
 * never one already texted to someone else whose link is still open (else two patients would race
 * for it), so a busy day of offers spreads over the calendar instead of piling on the same hour.
 * The front desk offers them, so the clinic's booking rules apply (Actor::Staff).
 */
class TimesToOffer
{
    /** Times per text. */
    public const COUNT = 3;

    /** How far ahead to look. */
    public const LOOK_AHEAD_DAYS = 14;

    /** No time sooner than this, so the patient has a moment to read the text. */
    public const MIN_NOTICE_HOURS = 2;

    public function __construct(private AvailabilityService $availability) {}

    /**
     * @return Collection<int, array{provider_id: int, location_id: int, starts_at: CarbonImmutable}>
     */
    public function suggest(AppointmentType $type, ?Provider $provider, ?Task $for = null): Collection
    {
        $from = CarbonImmutable::now()->addHours(self::MIN_NOTICE_HOURS);
        $held = $this->heldForOthers($for);
        $free = $this->availability->slots($type, $from, $from->addDays(self::LOOK_AHEAD_DAYS), Actor::Staff, $provider ? collect([$provider]) : null)
            ->reject(fn (array $slot) => $held->has(self::key($slot['provider_id'], $slot['starts_at'])));

        return $this->spreadOverDays($free)->map(fn (array $slot) => collect($slot)->only('provider_id', 'location_id', 'starts_at')->all());
    }

    /**
     * What this patient usually comes for: the type, provider and mode of their latest real visit
     * (past or booked), as long as the clinic still offers them. Null without such a visit.
     *
     * @return array{type: AppointmentType, provider: ?Provider, visit_mode: VisitMode}|null
     */
    public function usualVisit(Patient $patient): ?array
    {
        $last = $patient->sessions()->whereNull('appointments.patient_group_id')   // their own sessions: times texted are for them alone
            ->with('appointmentType', 'provider')
            ->whereIn('status', [AppointmentStatus::Completed, AppointmentStatus::CheckedIn, AppointmentStatus::Confirmed])
            ->whereHas('appointmentType', fn ($q) => $q->where('is_active', true))
            ->latest('appointments.starts_at')
            ->first();
        if ($last === null) {
            return null;
        }

        $stillSeesThem = $last->provider->is_active && $last->appointmentType->providers()->whereKey($last->provider_id)->exists();

        return ['type' => $last->appointmentType, 'provider' => $stillSeesThem ? $last->provider : null, 'visit_mode' => $last->visit_mode];
    }

    /** Whether this exact time can still be offered: free in the schedule and not held in someone else's open link. */
    public function canOffer(AppointmentType $type, Provider $provider, Location $location, CarbonImmutable $startsAt, ?Task $for = null): bool
    {
        return ! $this->heldForOthers($for)->has(self::key($provider->id, $startsAt))
            && $startsAt->gte(CarbonImmutable::now()->addHours(self::MIN_NOTICE_HOURS))
            && $this->availability->slots($type, $startsAt, $startsAt->addDay(), Actor::Staff, collect([$provider]), $location)
                ->contains(fn (array $slot) => $slot['starts_at']->equalTo($startsAt));
    }

    /**
     * Times texted in links that are still open (not expired, not revoked, nothing picked yet), other
     * than this task's own.
     *
     * @return Collection<string, true> keyed by provider and time
     */
    private function heldForOthers(?Task $for): Collection
    {
        return SlotOffer::query()
            ->whereHas('link', fn ($q) => $q->whereNull('revoked_at')->where('expires_at', '>', now()))
            ->whereNotExists(fn ($q) => $q->from('slot_offers as picked')
                ->whereColumn('picked.patient_access_token_id', 'slot_offers.patient_access_token_id')
                ->whereNotNull('picked.appointment_id'))
            ->when($for, fn ($q) => $q->where(fn ($q) => $q->whereNull('task_id')->orWhere('task_id', '<>', $for->id)))
            ->where('starts_at', '>', now())
            ->get(['provider_id', 'starts_at'])
            ->mapWithKeys(fn (SlotOffer $offer) => [self::key($offer->provider_id, $offer->starts_at) => true]);
    }

    /**
     * The earliest time on each of the first days that have one; with fewer such days, the next
     * earliest times fill the rest.
     *
     * @param  Collection<int, array<string, mixed>>  $slots  sorted by time
     * @return Collection<int, array<string, mixed>>
     */
    private function spreadOverDays(Collection $slots): Collection
    {
        $timezones = Location::whereIn('id', $slots->pluck('location_id')->unique())->pluck('timezone', 'id');
        $firstEachDay = $slots->unique(fn (array $slot) => $slot['starts_at']->setTimezone($timezones[$slot['location_id']])->toDateString())->take(self::COUNT);
        $chosen = $firstEachDay->keys();

        return $firstEachDay
            ->concat($slots->except($chosen)->take(self::COUNT - $firstEachDay->count()))
            ->sortBy('starts_at')
            ->values();
    }

    private static function key(int $providerId, CarbonImmutable $startsAt): string
    {
        return $providerId.'@'.$startsAt->utc()->toIso8601String();
    }
}
