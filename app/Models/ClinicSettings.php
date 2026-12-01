<?php

namespace App\Models;

use App\Enums\IdentityCheck;
use App\Enums\UnansweredRequest;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

/**
 * How the clinic works (Settings): one row per clinic, each setting a typed column with its default
 * and rules in the migration. Read it with ClinicSettings::current(); change it with
 * SaveClinicSettings (one section at a time, with its history).
 *
 * @property int $slot_step_minutes
 * @property int $late_cancel_hours
 * @property ?string $late_cancel_policy
 * @property int $reminder_hours
 * @property ?string $urgent_alert_phone
 * @property IdentityCheck $identity_check
 * @property bool $show_caller_name
 * @property int $approval_window_hours
 * @property string $texts_from 'HH:MM:SS', clinic time
 * @property string $texts_until
 * @property UnansweredRequest $unanswered_request
 */
class ClinicSettings extends Model
{
    use BelongsToOrganization, RecordsAuthors;

    /** Booking times can start on these steps (minutes); the database allows the same. */
    public const SLOT_STEPS = [5, 10, 15, 20, 30, 60];

    /** How long a visit request may wait for an answer, in working hours (BusinessClock); the database allows the same. */
    public const APPROVAL_WINDOWS = [2, 4, 8, 16, 24, 40];

    protected $guarded = ['id'];

    private ?string $clinicTimezone = null;

    /** The clinic the request works in. */
    public static function current(): self
    {
        return self::for(tenant_id() ?? throw new RuntimeException('No clinic: settings need a tenant.'));
    }

    /** A given clinic's settings (work that names its clinic, like a visit type's availability); made with the defaults the first time. */
    public static function for(int $organizationId): self
    {
        $settings = self::withoutGlobalScopes()->firstOrCreate(['organization_id' => $organizationId]);

        return $settings->wasRecentlyCreated ? $settings->refresh() : $settings;   // a new row's values are the database's defaults
    }

    protected function casts(): array
    {
        return [
            'slot_step_minutes' => 'integer',
            'late_cancel_hours' => 'integer',
            'reminder_hours' => 'integer',
            'identity_check' => IdentityCheck::class,
            'show_caller_name' => 'boolean',
            'approval_window_hours' => 'integer',
            'unanswered_request' => UnansweredRequest::class,
        ];
    }

    /**
     * The first moment at or after `$at` the clinic texts on its own (reminders, answers by its
     * rules), in the clinic's time zone: `$at` itself inside the texting hours, else the next
     * texts_from. Returned in UTC.
     */
    public function nextTextingMoment(CarbonInterface $at): CarbonImmutable
    {
        $local = CarbonImmutable::instance($at)->setTimezone($this->timezone());
        [$from, $until] = $this->textingHours($local);

        $next = match (true) {
            $local->lt($from) => $from,
            $local->lt($until) => $local,
            default => $this->textingHours($local->addDay())[0],
        };

        return $next->utc();   // a time is stored as given, so in UTC
    }

    /** The last moment at or before `$at` the clinic texts on its own: `$at` inside the texting hours, else the previous texts_until. */
    public function lastTextingMoment(CarbonInterface $at): CarbonImmutable
    {
        $local = CarbonImmutable::instance($at)->setTimezone($this->timezone());
        [$from, $until] = $this->textingHours($local);

        $last = match (true) {
            $local->gte($until) => $until,
            $local->gte($from) => $local,
            default => $this->textingHours($local->subDay())[1],
        };

        return $last->utc();
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} the texting hours of the day of `$local` */
    private function textingHours(CarbonImmutable $local): array
    {
        return [$local->setTimeFromTimeString($this->texts_from), $local->setTimeFromTimeString($this->texts_until)];
    }

    /** The clinic's time zone (Organization), read once per settings object. */
    private function timezone(): string
    {
        return $this->clinicTimezone ??= Organization::whereKey($this->organization_id)->value('timezone');
    }

    /** Whether a cancellation of a visit starting at this time counts as late. */
    public function isLateCancellation(DateTimeInterface $startsAt): bool
    {
        return $this->late_cancel_hours > 0 && $startsAt < now()->addHours($this->late_cancel_hours);
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
