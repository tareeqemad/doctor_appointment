<?php

namespace App\Actions\Tasks;

use App\Actions\Messages\TextPatient;
use App\Enums\Actor;
use App\Enums\TaskStatus;
use App\Enums\TokenPurpose;
use App\Enums\VisitMode;
use App\Models\AppointmentType;
use App\Models\Location;
use App\Models\Organization;
use App\Models\PatientAccessToken;
use App\Models\Provider;
use App\Models\SlotOffer;
use App\Models\Task;
use App\Services\AvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Instead of calling back: text the patient a few open times and a private link; they tap the one
 * that suits them and it is booked (PatientLinks\TimesLinkController). The text names only the clinic
 * and the times. The task waits a day for an answer and then comes back to the inbox.
 */
class TextOpenTimes
{
    /** How many times one text offers, each on a different day when there are enough days. */
    public const TIMES = 3;

    /** How far ahead the times are looked for. */
    public const LOOK_AHEAD_DAYS = 14;

    /** No time sooner than this, so the patient has a moment to read the text. */
    public const MIN_NOTICE_HOURS = 2;

    /** How long the link (and the offer) is good for. */
    public const VALID_HOURS = 48;

    /** When the task comes back if the patient hasn't picked. */
    public const WAIT_HOURS = 24;

    public function __construct(private AvailabilityService $availability, private TextPatient $textPatient) {}

    /** @return Collection<int, SlotOffer> */
    public function handle(Task $task, AppointmentType $type, ?Provider $provider, VisitMode $visitMode): Collection
    {
        $patient = $task->patient ?? throw ValidationException::withMessages(['appointment_type' => 'Times can only be texted to a patient on file.']);
        $patient->textablePhone() ?? throw ValidationException::withMessages(['appointment_type' => "This patient hasn't agreed to texts. Call them instead."]);

        $from = CarbonImmutable::now()->addHours(self::MIN_NOTICE_HOURS);
        $times = $this->spreadOverDays($this->availability->slots($type, $from, $from->addDays(self::LOOK_AHEAD_DAYS), Actor::Staff, $provider ? collect([$provider]) : null));
        if ($times->isEmpty()) {
            throw ValidationException::withMessages(['appointment_type' => 'No open times in the next '.self::LOOK_AHEAD_DAYS.' days for this visit.']);
        }

        $token = Str::random(40);
        $offers = DB::transaction(function () use ($task, $type, $visitMode, $times, $token) {
            $link = PatientAccessToken::create([
                'token_hash' => hash('sha256', $token),
                'purpose' => TokenPurpose::SlotOffer,
                'patient_id' => $task->patient_id,
                'scopes' => ['pick'],
                'created_by_type' => Actor::Staff,
                'expires_at' => now()->addHours(self::VALID_HOURS),
            ]);

            $offers = $times->map(fn (array $slot) => SlotOffer::create([
                'patient_access_token_id' => $link->id,
                'task_id' => $task->id,
                'appointment_type_id' => $type->id,
                'provider_id' => $slot['provider_id'],
                'location_id' => $slot['location_id'],
                'visit_mode' => $visitMode,
                'starts_at' => $slot['starts_at'],
            ]));

            $task->update(['status' => TaskStatus::Waiting, 'claimed_by_user_id' => null, 'claimed_at' => null, 'due_at' => now()->addHours(self::WAIT_HOURS)]);

            return $offers;
        });

        DB::afterCommit(fn () => $this->textPatient->handle($patient, $this->message($offers, route('times-link.show', $token))));

        return $offers;
    }

    /**
     * The earliest time on each of the first days that have one; if fewer days than TIMES, the next
     * earliest times fill the rest.
     *
     * @param  Collection<int, array{starts_at: CarbonImmutable, provider_id: int, location_id: int}>  $slots
     * @return Collection<int, array{starts_at: CarbonImmutable, provider_id: int, location_id: int}>
     */
    private function spreadOverDays(Collection $slots): Collection
    {
        $timezones = Location::whereIn('id', $slots->pluck('location_id')->unique())->pluck('timezone', 'id');
        $firstEachDay = $slots->unique(fn (array $slot) => $slot['starts_at']->setTimezone($timezones[$slot['location_id']])->toDateString())->take(self::TIMES);

        return $firstEachDay
            ->concat($slots->reject(fn (array $slot) => $firstEachDay->contains($slot))->take(self::TIMES - $firstEachDay->count()))
            ->sortBy('starts_at')
            ->values();
    }

    /** @param  Collection<int, SlotOffer>  $offers */
    private function message(Collection $offers, string $url): string
    {
        $clinic = Organization::findOrFail(tenant_id());
        $times = $offers->map(fn (SlotOffer $offer) => $offer->starts_at->setTimezone($offer->location->timezone)->format('D M j g:i A'))->implode(', ');

        return "{$clinic->name}: we can see you {$times}. Tap to pick one: {$url} Reply STOP to opt out.";
    }
}
