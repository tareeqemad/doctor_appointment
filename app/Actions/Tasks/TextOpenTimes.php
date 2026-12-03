<?php

namespace App\Actions\Tasks;

use App\Actions\Messages\TextPatient;
use App\Enums\Actor;
use App\Enums\TaskOutcome;
use App\Enums\TaskStatus;
use App\Enums\TokenPurpose;
use App\Enums\VisitMode;
use App\Models\AppointmentType;
use App\Models\Location;
use App\Models\Organization;
use App\Models\OrganizationSettings;
use App\Models\Patient;
use App\Models\PatientAccessToken;
use App\Models\Provider;
use App\Models\SlotOffer;
use App\Models\Task;
use App\Services\SmsService;
use App\Services\TimesToOffer;
use App\Support\Messaging\ClientTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Instead of calling back: text the patient a few open times and a private link; they tap one and it
 * is booked (PatientLinks\TimesLinkController). The text names only the clinic and the times.
 *
 *  - The exact times the front desk saw in the preview are sent, each checked again under a lock per
 *    clinic, so two people sending at once never offer the same time to two patients.
 *  - A new offer for the same task replaces the earlier one (its link stops working, its times free up).
 *  - "We tried calling first" records the no-answer and the text says sorry we missed you: one text, not two.
 *  - The task waits until the link expires, then comes back to the inbox if nothing was picked.
 */
class TextOpenTimes
{
    /** How long the link (and the offer) is good for; the task comes back when it ends. */
    public const VALID_HOURS = 24;

    public function __construct(private TimesToOffer $timesToOffer, private TextPatient $textPatient) {}

    /**
     * `$politely`: sent by the clinic's rules on their own (a request no one answered), so the text
     * waits for the texting hours (TextPatient).
     *
     * @param  Collection<int, array{provider: Provider, location: Location, starts_at: CarbonImmutable}>  $times
     * @return Collection<int, SlotOffer>
     */
    public function handle(Task $task, AppointmentType $type, VisitMode $visitMode, Collection $times, bool $triedCalling = false, bool $politely = false): Collection
    {
        $this->ensureCanText($task);
        if ($times->isEmpty() || $times->count() > TimesToOffer::COUNT) {
            throw ValidationException::withMessages(['times' => 'Offer between 1 and '.TimesToOffer::COUNT.' times.']);
        }

        $token = Str::random(40);
        // the patient gets the whole time to pick: counted from when the text goes (after the night, when it waits)
        $zone = ClientTime::zone($task->patient, $times->first()['location']->timezone);   // where the patient is: their night
        $sentAt = $politely ? OrganizationSettings::current()->nextTextingMoment(now(), $zone) : now();
        $offers = DB::transaction(function () use ($task, $type, $visitMode, $times, $triedCalling, $token, $sentAt) {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['slot-offers:'.tenant_id()]);

            foreach ($times as $time) {
                if (! $this->timesToOffer->canOffer($type, $time['provider'], $time['location'], $time['starts_at'], $task)) {
                    throw ValidationException::withMessages(['times' => self::when($time['starts_at'], $time['location']).' was just taken. Look at the times again.']);
                }
            }

            $task->closeOpenOffers();   // a new offer replaces the earlier one
            $link = PatientAccessToken::create([
                'token_hash' => hash('sha256', $token),
                'purpose' => TokenPurpose::SlotOffer,
                'patient_id' => $task->patient_id,
                'scopes' => ['pick'],
                'created_by_type' => Actor::Staff,
                'expires_at' => $sentAt->addHours(self::VALID_HOURS),
            ]);
            $offers = $times->map(fn (array $time) => SlotOffer::create([
                'patient_access_token_id' => $link->id,
                'task_id' => $task->id,
                'appointment_type_id' => $type->id,
                'provider_id' => $time['provider']->id,
                'location_id' => $time['location']->id,
                'visit_mode' => $visitMode,
                'starts_at' => $time['starts_at'],
            ])->setRelation('location', $time['location']));

            if ($triedCalling) {
                $task->attempts()->create(['outcome' => TaskOutcome::NoAnswer, 'note' => 'Texted times to pick from']);
            }
            $task->update(['status' => TaskStatus::Waiting, 'claimed_by_user_id' => null, 'claimed_at' => null, 'due_at' => $link->expires_at]);

            return $offers;
        });

        $times = $offers->map(fn (SlotOffer $offer) => ['starts_at' => $offer->starts_at, 'location' => $offer->location]);
        DB::afterCommit(fn () => $this->textPatient->handle($task->patient, self::message(Organization::current()->name, $times, route('times-link.show', $token), $triedCalling, $task->patient), politely: $politely, timezone: $zone));

        return $offers;
    }

    /**
     * For many tasks at once: the patient's usual visit, the suggested times, sent.
     *
     * @return Collection<int, SlotOffer>
     *
     * @throws ValidationException with the reason it can't be done for this task
     */
    public function withUsualVisit(Task $task): Collection
    {
        $this->ensureCanText($task);
        $usual = $this->timesToOffer->usualVisit($task->patient) ?? throw ValidationException::withMessages(['times' => clinic_words('no earlier :visit to go by')]);
        $slots = $this->timesToOffer->suggest($usual['type'], $usual['provider'], $task);
        if ($slots->isEmpty()) {
            throw ValidationException::withMessages(['times' => 'no open times in the next '.TimesToOffer::LOOK_AHEAD_DAYS.' days']);
        }

        return $this->handle($task, $usual['type'], $usual['visit_mode'], self::resolve($slots));
    }

    /** Only to a patient on file who agreed to texts, on a task still open. */
    public function ensureCanText(Task $task): void
    {
        match (true) {
            $task->status === TaskStatus::Done => throw ValidationException::withMessages(['times' => 'already done']),
            $task->patient === null => throw ValidationException::withMessages(['times' => 'not linked to a chart yet']),
            $task->patient->textablePhone() === null => throw ValidationException::withMessages(['times' => clinic_words("the :person hasn't agreed to texts")]),
            ! SmsService::canText($task->organization_id) => throw ValidationException::withMessages(['times' => "the clinic's texting isn't on (Settings → Texting)"]),
            default => null,
        };
    }

    /**
     * The text, the same in the preview and when sent.
     *
     * @param  Collection<int, array{starts_at: CarbonImmutable, location: Location}>  $times
     */
    public static function message(string $clinic, Collection $times, string $url, bool $missedThem = false, ?Patient $for = null): string
    {
        $list = $times->map(fn (array $time) => self::when($time['starts_at'], $time['location'], $for))->implode(', ');

        $opening = $missedThem ? "sorry we missed you. We can see you {$list}." : "we can see you {$list}.";

        return "{$clinic}: {$opening} Tap to pick one: {$url} Reply STOP to opt out.";
    }

    /**
     * Slots (ids) to the models the action takes.
     *
     * @param  Collection<int, array{provider_id: int, location_id: int, starts_at: CarbonImmutable}>  $slots
     * @return Collection<int, array{provider: Provider, location: Location, starts_at: CarbonImmutable}>
     */
    public static function resolve(Collection $slots): Collection
    {
        $providers = Provider::whereIn('id', $slots->pluck('provider_id'))->get()->keyBy('id');
        $locations = Location::whereIn('id', $slots->pluck('location_id'))->get()->keyBy('id');

        return $slots->map(fn (array $slot) => ['provider' => $providers[$slot['provider_id']], 'location' => $locations[$slot['location_id']], 'starts_at' => $slot['starts_at']]);
    }

    /** In the patient's time when it's for them (ClientTime), else the clinic's. */
    private static function when(CarbonImmutable $startsAt, Location $location, ?Patient $for = null): string
    {
        return $for ? ClientTime::say($startsAt, $for, $location->timezone, 'D M j g:i A') : $startsAt->setTimezone($location->timezone)->format('D M j g:i A');
    }
}
