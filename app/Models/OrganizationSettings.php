<?php

namespace App\Models;

use App\Enums\IdentityCheck;
use App\Enums\MessagePrivacy;
use App\Enums\MinorMessages;
use App\Enums\NoteFormat;
use App\Enums\PeopleTerm;
use App\Enums\SuperbillPayTo;
use App\Enums\UnansweredRequest;
use App\Enums\VisitTerm;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\RecordsAuthors;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * How the clinic works (Settings): one row per clinic, each setting a typed column with its default
 * and rules in the migration. Read it with OrganizationSettings::current(); change it with
 * SaveOrganizationSettings (one section at a time, with its history).
 *
 * @property int $slot_step_minutes
 * @property int $late_cancel_hours
 * @property int $follow_up_after_days
 * @property bool $follow_up_to_inbox
 * @property NoteFormat $note_format
 * @property Carbon $notes_from
 * @property int $note_due_days
 * @property PeopleTerm $people_term
 * @property VisitTerm $visit_term
 * @property bool $show_mrn
 * @property ?string $late_cancel_policy
 * @property int $reminder_hours
 * @property MessagePrivacy $message_privacy
 * @property MinorMessages $minor_messages_child
 * @property MinorMessages $minor_messages_teen
 * @property int $teen_from_age
 * @property ?string $message_name
 * @property ?string $urgent_alert_phone
 * @property IdentityCheck $identity_check
 * @property bool $show_caller_name
 * @property int $approval_window_hours
 * @property string $texts_from 'HH:MM:SS', clinic time
 * @property string $texts_until
 * @property bool $pulse_answers_texts Pulse converses with patients who text (TextWithPulse)
 * @property ?string $text_reply sent when a patient's text opens a call-back; null = no reply
 * @property UnansweredRequest $unanswered_request
 * @property int $returning_within_months
 * @property bool $returning_same_provider
 * @property int $crisis_pause_days
 * @property int $auto_approve_upcoming_limit
 * @property int $online_request_limit
 * @property ?string $request_alert_phone E.164
 * @property int $request_alert_minutes
 * @property ?string $billing_email printed on superbills (null: the clinic mailbox's)
 * @property ?string $billing_address_line1 printed on superbills (null: the first location's)
 * @property SuperbillPayTo $superbill_pay_to
 * @property ?string $superbill_footer
 * @property bool $superbill_signature
 * @property string $telehealth_place_of_service '10' or '02'
 * @property int $superbill_monthly_day 0 = off
 * @property ?int $superbill_share_after_hours null = staff share by hand
 */
class OrganizationSettings extends Model
{
    use BelongsToOrganization, RecordsAuthors;

    /** Booking times can start on these steps (minutes); the database allows the same. */
    public const SLOT_STEPS = [5, 10, 15, 20, 30, 60];

    /** How long a visit request may wait for an answer, in working hours (BusinessClock); the database allows the same. */
    public const APPROVAL_WINDOWS = [2, 4, 8, 16, 24, 40];

    /** "Returning" means seen within this many months (36: the US established-patient rule); the database allows the same. */
    public const RETURNING_WINDOWS = [6, 12, 24, 36, 60];

    /** No booking at once this many days after a crisis call (0: only the call itself); the database allows the same. */
    public const CRISIS_PAUSES = [0, 7, 14, 30, 90];

    /** Days after the last visit, with none ahead, before a client is due a follow-up (0 = off). */
    public const FOLLOW_UP_AFTER = [0, 14, 21, 30, 45, 60];

    /** How long before its deadline a request is raised (minutes); the database allows the same. */
    public const REQUEST_ALERT_LEADS = [30, 60, 120, 240];

    /**
     * The reply a patient gets when their text reaches the inbox: when to expect an answer, and that the
     * number isn't watched for emergencies (911, and 988, the US crisis line). The clinic can reword it.
     */
    public const DEFAULT_TEXT_REPLY = "Thanks, we got your text and will get back to you during office hours. This number isn't watched for emergencies: call 911, or call or text 988.";

    protected $guarded = ['id'];

    private ?string $clinicTimezone = null;

    /** A session before this has an overdue note (the clinic gives note_due_days after the session). */
    public function noteOverdueBefore(): CarbonInterface
    {
        return now()->subDays($this->note_due_days + 1);
    }

    /** The name the clinic's messages to clients start with: its short message name, else its name. */
    public function messageName(): string
    {
        return $this->message_name ?: Organization::findOrFail($this->organization_id)->name;
    }

    /** Who a client under 18 of this age gets messages through, unless their chart says otherwise. */
    public function minorMessagesAt(int $age): MinorMessages
    {
        return $age < $this->teen_from_age ? $this->minor_messages_child : $this->minor_messages_teen;
    }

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
            'follow_up_after_days' => 'integer',
            'follow_up_to_inbox' => 'boolean',
            'note_format' => NoteFormat::class,
            'notes_from' => 'date',
            'ai_note_drafts' => 'boolean',
            'note_due_days' => 'integer',
            'people_term' => PeopleTerm::class,
            'visit_term' => VisitTerm::class,
            'show_mrn' => 'boolean',
            'reminder_hours' => 'integer',
            'message_privacy' => MessagePrivacy::class,
            'minor_messages_child' => MinorMessages::class,
            'minor_messages_teen' => MinorMessages::class,
            'teen_from_age' => 'integer',
            'identity_check' => IdentityCheck::class,
            'show_caller_name' => 'boolean',
            'approval_window_hours' => 'integer',
            'unanswered_request' => UnansweredRequest::class,
            'returning_within_months' => 'integer',
            'returning_same_provider' => 'boolean',
            'pulse_answers_texts' => 'boolean',
            'crisis_pause_days' => 'integer',
            'auto_approve_upcoming_limit' => 'integer',
            'online_request_limit' => 'integer',
            'request_alert_minutes' => 'integer',
            'superbill_pay_to' => SuperbillPayTo::class,
            'superbill_signature' => 'boolean',
            'superbill_monthly_day' => 'integer',
            'superbill_share_after_hours' => 'integer',
        ];
    }

    /**
     * The first moment at or after `$at` the clinic texts on its own (reminders, answers by its
     * rules), in `$timezone` (the visit's location: where the patient is), else the clinic's: `$at` itself inside the texting hours, else the next
     * texts_from. Returned in UTC.
     */
    public function nextTextingMoment(CarbonInterface $at, ?string $timezone = null): CarbonImmutable
    {
        $local = CarbonImmutable::instance($at)->setTimezone($timezone ?? $this->timezone());
        [$from, $until] = $this->textingHours($local);

        $next = match (true) {
            $local->lt($from) => $from,
            $local->lt($until) => $local,
            default => $this->textingHours($local->addDay())[0],
        };

        return $next->utc();   // a time is stored as given, so in UTC
    }

    /** The last moment at or before `$at` the clinic texts on its own: `$at` inside the texting hours, else the previous texts_until. */
    public function lastTextingMoment(CarbonInterface $at, ?string $timezone = null): CarbonImmutable
    {
        $local = CarbonImmutable::instance($at)->setTimezone($timezone ?? $this->timezone());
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
