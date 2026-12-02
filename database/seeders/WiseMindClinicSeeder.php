<?php

namespace Database\Seeders;

use App\Actions\Access\InstallSystemRoles;
use App\Actions\Appointments\VisitRequestTask;
use App\Actions\Forms\SaveFormAnswers;
use App\Actions\Forms\SaveFormTemplate;
use App\Actions\Settings\InstallDefaultConstants;
use App\Actions\Settings\InstallDefaultEscalationRules;
use App\Enums\Actor;
use App\Enums\AllowedVisitMode;
use App\Enums\AppointmentCategory;
use App\Enums\AppointmentStatus;
use App\Enums\ApprovalPolicy;
use App\Enums\BlockType;
use App\Enums\CancellationParty;
use App\Enums\Channel;
use App\Enums\ClientGroupKind;
use App\Enums\ConfirmationMethod;
use App\Enums\Direction;
use App\Enums\HandoffMode;
use App\Enums\HandoffReason;
use App\Enums\MessageAuthor;
use App\Enums\MessageStatus;
use App\Enums\PatientFormStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Enums\TypeAudience;
use App\Enums\VisitMode;
use App\Models\AgentConversation;
use App\Models\AgentEscalationRule;
use App\Models\AgentHandoff;
use App\Models\Appointment;
use App\Models\AppointmentType;
use App\Models\ClientGroup;
use App\Models\ClinicPhoneNumber;
use App\Models\ClinicSettings;
use App\Models\FormTemplate;
use App\Models\Location;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Patient;
use App\Models\PatientForm;
use App\Models\PatientMessage;
use App\Models\Plan;
use App\Models\ProgressNote;
use App\Models\Provider;
use App\Models\Role;
use App\Models\ScheduleTemplate;
use App\Models\Subscription;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkQueue;
use App\Support\BlindIndex;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The pilot clinic, The Wise Mind Group, as its website describes it (thewisemindgroup.com, read
 * Dec 2026): Danielle Szasz, LMFT (Utah and California), clinical therapy online for adults in UT
 * and CA, private pay; Elijah Szasz, Pain Reprocessing Therapy coach (coaching, not therapy). Free
 * consultation, 1-hour sessions, 2-hour intensives, 15-minute urgent check-ins; 24-hour cancellation,
 * 100% of the fee after that; "not a crisis service": 911 or 988.
 *
 * Not on the site, so chosen here for the trial (she changes them in Settings): office hours, the
 * consultation length (the site says 15 and 20 minutes), and every client: all fictional.
 *
 * Her sign-in: WISE_MIND_EMAIL (the clinic's published address by default) and WISE_MIND_PASSWORD,
 * or a new random password printed once. WISE_MIND_PHONE: her mobile, for crisis and request alerts.
 */
class WiseMindClinicSeeder extends Seeder
{
    private const TIMEZONE = 'America/Denver';

    /** Danielle's week (assumed: not on the site): Monday to Thursday, sessions on the hour. */
    private const THERAPY_HOURS = ['09:00', '10:00', '11:00', '13:00', '14:00', '15:00', '16:00'];

    /** Elijah's coaching clients, one hour each (Tuesday and Thursday afternoons). */
    /** Referral sources, in turn, for the seeded clients (null: never asked). */
    private const REFERRALS = ['psychology_today', 'psychology_today', 'another_provider', 'friend_family', 'psychology_today', 'search', 'current_client', null];

    /** The client (by position) who finished treatment six weeks ago: Journey → Ended care. */
    private const FINISHED = 16;

    /** Clients (by position) whose sessions stopped five weeks ago: due a follow-up. */
    private const DRIFTED_OFF = [17, 18];

    private const COACHING_HOURS = [[2, '13:00'], [2, '14:00'], [4, '13:00'], [4, '14:00']];

    private const SESSION_MINUTES = 60;

    public function run(): void
    {
        (new InstallSystemRoles)->handle();
        $this->callOnce(PlanSeeder::class);

        $clinic = Organization::create(['name' => 'The Wise Mind Group', 'timezone' => self::TIMEZONE]);
        app(TenantContext::class)->enter($clinic->id);
        (new InstallDefaultConstants)->handle($clinic);
        (new InstallDefaultEscalationRules)->handle($clinic);

        $online = Location::create(['name' => 'Online (Utah & California)', 'phone' => '(415) 340-1340', 'timezone' => self::TIMEZONE]);
        ClinicPhoneNumber::create(['number' => '+14153401340']);

        $email = env('WISE_MIND_EMAIL', 'hello@thewisemindgroup.com');
        $password = env('WISE_MIND_PASSWORD') ?: Str::password(16, symbols: false);
        $danielleUser = User::create(['name' => 'Danielle Szasz, LMFT', 'email' => $email, 'password' => $password, 'email_verified_at' => now()]);
        $membership = OrganizationUser::create(['organization_id' => $clinic->id, 'user_id' => $danielleUser->id, 'is_active' => true, 'joined_at' => now()]);
        $membership->roles()->attach(Role::whereNull('organization_id')->where('slug', InstallSystemRoles::CLINIC_ADMIN)->value('id'), ['organization_id' => $clinic->id]);

        $mobile = env('WISE_MIND_PHONE') ? BlindIndex::normalizePhone(env('WISE_MIND_PHONE')) : null;   // her own phone: never in the code
        ClinicSettings::current()->update([
            'urgent_alert_phone' => $mobile,    // a crisis: texted at once
            'request_alert_phone' => $mobile,   // requests about to run out of time
            'late_cancel_hours' => 24,
            'notes_from' => now()->subWeeks(4)->toDateString(),   // her notes before Vistora stay in SessionsHealth
            'note_format' => 'soap',
            'people_term' => 'client',   // a therapy practice: clients, not patients
            'visit_term' => 'session',   // and sessions, not visits
            'show_mrn' => false,         // she has never used record numbers
            'late_cancel_policy' => 'Cancelling with less than 24 hours\' notice, or not logging in within 15 minutes of the start, is charged 100% of the session fee.',
            'text_reply' => 'Thanks for your text. We typically respond within one business day. This is not a crisis service: if you are in danger, call 911, or call or text 988.',
        ]);
        AgentEscalationRule::query()->update(['approved_at' => now(), 'approved_by_user_id' => $danielleUser->id]);   // she reviews them in Settings → Pulse safety

        $danielle = Provider::create([
            'user_id' => $danielleUser->id, 'first_name' => 'Danielle', 'last_name' => 'Szasz', 'credential_suffix' => 'LMFT',
            'specialty' => 'marriage_family_therapy', 'color' => '#2EC4B6',
        ]);
        $danielle->licenses()->createMany([['state' => 'UT', 'license_number' => '12426463-3902'], ['state' => 'CA', 'license_number' => '96675']]);
        $elijah = Provider::create(['first_name' => 'Elijah', 'last_name' => 'Szasz', 'credential_suffix' => 'PRT Coach', 'color' => '#7C5CFF']);
        foreach ([$danielle, $elijah] as $provider) {
            $provider->locations()->attach($online->id, ['organization_id' => $clinic->id]);
        }

        $types = $this->visitTypes($clinic, $danielle, $elijah);
        $this->weeks($danielle, $elijah, $online);

        $clients = Patient::factory(24)->for($clinic)->create(['status' => 'active', 'date_of_birth' => fn () => fake()->dateTimeBetween('-60 years', '-25 years')]);   // adults, working professionals
        $clients->each(fn (Patient $client, int $index) => $client->addresses()->create(['address_type' => 'home', 'state' => $index % 3 === 0 ? 'CA' : 'UT', 'is_primary' => true]));
        $clients->each(fn (Patient $client, int $index) => $client->update([
            'primary_provider_id' => ($index >= 20 ? $elijah : $danielle)->id,   // the last four coach with Elijah
            'referral_source' => self::REFERRALS[$index % count(self::REFERRALS)],   // how a private-pay practice fills: mostly Psychology Today and word of mouth
        ]));
        $this->sessions($danielle, $elijah, $online, $types, $clients, $danielleUser);
        $this->couple($danielle, $online, $types['COUPLES'], $danielleUser);
        $this->notes($danielle, $danielleUser);
        $clients->get(self::FINISHED)->update(['status' => 'inactive', 'ended_care_on' => now()->subWeeks(6)->toDateString(), 'ended_care_reason' => 'finished_treatment']);
        $this->inbox($clients, $types['INTAKE'], $danielle, $online);
        $this->forms($clients);

        Subscription::create([
            'plan_id' => Plan::where('code', 'starter')->value('id'), 'status' => SubscriptionStatus::Trialing, 'provider_seats' => 2,
            'trial_ends_on' => today()->addDays(30), 'current_period_starts_on' => today(), 'current_period_ends_on' => today()->addDays(30),
        ]);
        app(TenantContext::class)->organizationId = null;

        $this->command?->info("The Wise Mind Group: {$email} / {$password}");
    }

    /** @return array<string, AppointmentType> by code */
    private function visitTypes(Organization $clinic, Provider $danielle, Provider $elijah): array
    {
        // [name, code, category, minutes, who, online booking, Pulse books, approval, for whom]
        $rows = [
            ['Free consultation', 'CONSULT', AppointmentCategory::NewPatient, 15, [$danielle, $elijah], true, true, ApprovalPolicy::Never],
            ['Intake session', 'INTAKE', AppointmentCategory::NewPatient, 60, [$danielle], false, true, ApprovalPolicy::Always],
            ['Therapy session', 'THERAPY', AppointmentCategory::FollowUp, 60, [$danielle], false, true, ApprovalPolicy::NewPatients],
            ['Couples session', 'COUPLES', AppointmentCategory::FollowUp, 60, [$danielle], false, true, ApprovalPolicy::Always, TypeAudience::Couple],
            ['Intensive', 'INTENSIVE', AppointmentCategory::Procedure, 120, [$danielle], false, false, ApprovalPolicy::Always],
            ['Urgent check-in', 'CHECKIN', AppointmentCategory::SameDay, 15, [$danielle], false, false, ApprovalPolicy::Always],
            ['Coaching session', 'COACHING', AppointmentCategory::FollowUp, 60, [$elijah], false, true, ApprovalPolicy::NewPatients],
        ];

        return collect($rows)->mapWithKeys(function (array $row) use ($clinic) {
            [$name, $code, $category, $minutes, $who, $online, $pulse, $approval] = $row;
            $audience = $row[8] ?? TypeAudience::Individual;
            $type = AppointmentType::create([
                'name' => $name, 'code' => $code, 'category' => $category, 'default_duration_minutes' => $minutes,
                'allowed_visit_mode' => AllowedVisitMode::Telehealth, 'can_patient_book' => $online, 'can_agent_book' => $pulse, 'approval_policy' => $approval, 'audience' => $audience,
            ]);
            $type->providers()->attach(collect($who)->mapWithKeys(fn (Provider $p) => [$p->id => ['organization_id' => $clinic->id]]));

            return [$code => $type];
        })->all();
    }

    /** Danielle Monday to Thursday, Elijah Tuesday and Thursday afternoons (assumed). */
    private function weeks(Provider $danielle, Provider $elijah, Location $online): void
    {
        foreach ([[$danielle, [1, 2, 3, 4], [['09:00', '12:00'], ['13:00', '17:00']]], [$elijah, [2, 4], [['13:00', '17:00']]]] as [$provider, $days, $sessions]) {
            $week = ScheduleTemplate::create(['provider_id' => $provider->id, 'location_id' => $online->id, 'name' => 'Regular week', 'starts_on' => now()->subMonths(2)->startOfMonth()->toDateString()]);
            foreach ($days as $day) {
                foreach ($sessions as [$from, $to]) {
                    $week->blocks()->create(['day_of_week' => $day, 'start_time' => $from, 'end_time' => $to, 'block_type' => BlockType::Open, 'can_patient_book' => true]);
                }
            }
        }
    }

    /**
     * Danielle's signed notes for her sessions until a few days ago; the last few are still to write
     * (Notes). Fictional and general: no real client, no real clinical detail.
     */
    private function notes(Provider $danielle, User $danielleUser): void
    {
        $themes = ['work stress and sleep', 'a conflict with their partner', 'grief around a parent\'s illness', 'anxiety before a career change', 'setting boundaries with family', 'burnout and chronic pain'];
        Appointment::query()
            ->where('provider_id', $danielle->id)
            ->where('status', AppointmentStatus::Completed)
            ->where('starts_at', '<', now()->subDays(4))
            ->where('starts_at', '>=', now()->subWeeks(4))
            ->orderBy('starts_at')
            ->get()
            ->each(function (Appointment $visit, int $i) use ($danielleUser, $themes) {
                $theme = $themes[$visit->patient_id % count($themes)];
                ProgressNote::create([
                    'appointment_id' => $visit->id, 'patient_id' => $visit->patient_id, 'provider_id' => $visit->provider_id, 'format' => 'soap',
                    'content' => [
                        'subjective' => "Client reported continued focus on {$theme}. Described the week as ".['somewhat better', 'mixed', 'harder than usual'][$i % 3].'.',
                        'objective' => 'Engaged and on time (telehealth). Affect congruent; speech normal; no signs of acute distress.',
                        'assessment' => 'Making gradual progress toward goals. No safety concerns raised; denies SI/HI.',
                        'plan' => 'Continue weekly sessions. Practice the grounding exercise between sessions; revisit next week.',
                    ],
                    'signed_at' => $visit->ends_at->addHours(2), 'signed_by_user_id' => $danielleUser->id,
                    'created_by_user_id' => $danielleUser->id,
                ]);
            });
    }

    /**
     * Weekly sessions, three weeks back and three ahead: each client keeps their hour with Danielle
     * (a few coaching clients with Elijah), the past completed with the odd late cancel or no-show.
     * Two clients stopped coming a month ago with nothing booked: they show as due a follow-up.
     *
     * @param  array<string, AppointmentType>  $types
     * @param  Collection<int, Patient>  $clients
     */
    private function sessions(Provider $danielle, Provider $elijah, Location $online, array $types, Collection $clients, User $bookedBy): void
    {
        $now = CarbonImmutable::now(self::TIMEZONE);
        $hours = collect([1, 2, 3, 4])->crossJoin(self::THERAPY_HOURS)->shuffle(7)->values();

        foreach ($clients as $index => $client) {
            $coaching = $index >= 20;
            [$weekday, $hour] = $coaching ? self::COACHING_HOURS[$index - 20] : $hours[$index];
            $weeks = match (true) {
                in_array($index, self::DRIFTED_OFF, true) => range(-6, -5),
                $index === self::FINISHED => range(-8, -6),
                default => range(-3, 3),
            };
            foreach ($weeks as $weekOffset) {
                $startsAt = $now->startOfWeek()->addWeeks($weekOffset)->addDays($weekday - 1)->setTimeFromTimeString($hour);
                $status = match (true) {
                    $startsAt->isFuture() => AppointmentStatus::Confirmed,
                    fake()->boolean(6) => AppointmentStatus::NoShow,
                    fake()->boolean(6) => AppointmentStatus::Cancelled,
                    default => AppointmentStatus::Completed,
                };
                Appointment::create([
                    'patient_id' => $client->id, 'provider_id' => ($coaching ? $elijah : $danielle)->id, 'location_id' => $online->id,
                    'appointment_type_id' => $types[$coaching ? 'COACHING' : 'THERAPY']->id, 'visit_mode' => VisitMode::Telehealth,
                    'starts_at' => $startsAt->utc(), 'ends_at' => $startsAt->addMinutes(self::SESSION_MINUTES)->utc(),
                    'booked_by_type' => Actor::Staff, 'created_by_user_id' => $bookedBy->id, 'status' => $status,
                    ...match ($status) {
                        AppointmentStatus::Cancelled => ['cancelled_at' => $startsAt->subHours(5)->utc(), 'cancelled_by_party' => CancellationParty::Patient, 'cancellation_reason' => 'schedule_conflict', 'is_late_cancellation' => true],
                        AppointmentStatus::Completed => ['confirmed_at' => $startsAt->subDay()->utc(), 'confirmation_method' => ConfirmationMethod::Link, 'completed_at' => $startsAt->addMinutes(self::SESSION_MINUTES)->utc()],
                        default => ['confirmed_at' => $startsAt->subDay()->utc(), 'confirmation_method' => ConfirmationMethod::Link],
                    },
                ]);
            }
        }
    }

    /**
     * A couple she sees together every other week (an LMFT's work): each has their own chart, and the
     * sessions together are the couple's. Fictional people.
     */
    /**
     * Her intake paperwork, sent by itself to each new client: a questionnaire, the consents she has
     * them sign. Sample wording for the demo: she replaces it with her practice's own in Settings → Intake forms.
     * Jordan and Taylor did theirs before their first session together; one client still has a form waiting.
     */
    private function forms(Collection $clients): void
    {
        $save = app(SaveFormTemplate::class);
        $field = fn (string $type, string $label, bool $required = false, array $options = [], ?string $help = null) => ['key' => Str::lower(Str::random(8)), 'type' => $type, 'label' => $label, 'help' => $help, 'required' => $required, 'options' => $options];

        $intake = $save->handle(new FormTemplate, ['name' => 'Client intake questionnaire', 'is_for_new_clients' => true, 'is_active' => true], [
            $field('text', 'A few questions before we meet, so our first session can start where it matters to you. Answer what you are comfortable with.'),
            $field('long', 'What brings you to therapy right now?', true),
            $field('long', 'What would you like to be different when we finish working together?'),
            $field('yes_no', 'Have you been in therapy before?', true),
            $field('choices', 'Which of these have you noticed lately?', false, ['Trouble sleeping', 'Low mood', 'Worry or anxiety', 'Stress at work', 'Relationship strain', 'Chronic pain'], 'Tick any that fit.'),
            $field('long', 'Medications you take now (and for what)'),
            $field('short', 'Emergency contact: name and relationship', true),
            $field('short', 'Emergency contact: phone number', true),
        ], false);
        $consent = $save->handle(new FormTemplate, ['name' => 'Informed consent for therapy', 'is_for_new_clients' => true, 'is_active' => true], [
            $field('text', "Therapy is a collaborative process. Sessions are 50 minutes, online, and private-pay.\n\nWhat you share is confidential, with the limits the law sets: if you or someone else is at risk of serious harm, if a child or vulnerable adult is being harmed, or if a court orders records.\n\nYou can ask questions about the process at any time, and you may end therapy whenever you choose."),
            $field('text', 'Cancellations: please give at least 24 hours notice. A session cancelled later, or missed, is charged in full.'),
        ], true);
        $telehealth = $save->handle(new FormTemplate, ['name' => 'Telehealth consent', 'is_for_new_clients' => true, 'is_active' => true], [
            $field('text', "Sessions take place by secure video. Join from a private place where you won't be overheard, and on a connection you trust.\n\nIf the video drops, your therapist will call the number on your file. In an emergency, call 911 or 988."),
            $field('short', 'Where will you usually be during sessions? (city and state)', true, [], 'Your therapist must be licensed where you are.'),
        ], true);

        $jordanAndTaylor = Patient::where('last_name', 'Brooks')->whereIn('first_name', ['Jordan', 'Taylor'])->get();
        $from = Request::create('/', 'POST', server: ['REMOTE_ADDR' => '203.0.113.24', 'HTTP_USER_AGENT' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) Mobile/15E148 Safari/604.1']);
        $signature = 'M 60 140 L 90 80 L 110 130 L 140 70 L 170 140 L 200 120 L 230 125 M 260 135 L 300 90 L 330 140 L 380 110 L 420 128';
        foreach ($jordanAndTaylor as $person) {
            foreach ([$intake, $consent, $telehealth] as $template) {
                $form = PatientForm::create(['patient_id' => $person->id, 'form_template_id' => $template->id, 'form_template_version_id' => $template->latestVersion->id, 'status' => PatientFormStatus::Sent]);
                $answers = $template->is($intake) ? collect($template->latestVersion->fields)->where('type', '<>', 'text')->mapWithKeys(fn (array $q) => [$q['key'] => match ($q['type']) {
                    'yes_no' => 'no',
                    'choices' => ['Stress at work', 'Relationship strain'],
                    'short' => str_contains($q['label'], 'phone') ? '(801) 555-0147' : 'Sam Brooks, brother',
                    default => match (true) {
                        str_contains($q['label'], 'brings you') => 'We keep having the same argument about work and time together.',
                        str_contains($q['label'], 'different') => 'To talk about it without it turning into a fight, and to plan time for us.',
                        default => 'None',
                    },
                }])->all() : collect($template->latestVersion->fields)->where('type', 'short')->mapWithKeys(fn (array $q) => [$q['key'] => 'Salt Lake City, UT'])->all();
                app(SaveFormAnswers::class)->handle($form, $answers, true, $template->latestVersion->needs_signature ? ['name' => $person->full_name, 'signature' => $signature] : null, $from);
            }
        }

        $waiting = $clients->get(5);
        PatientForm::create(['patient_id' => $waiting->id, 'form_template_id' => $telehealth->id, 'form_template_version_id' => $telehealth->latestVersion->id, 'status' => PatientFormStatus::Sent]);
    }

    private function couple(Provider $danielle, Location $online, AppointmentType $couples, User $bookedBy): void
    {
        [$jordan, $taylor] = collect(['Jordan', 'Taylor'])->map(fn (string $first) => Patient::factory()->create([
            'organization_id' => $danielle->organization_id,
            'first_name' => $first, 'last_name' => 'Brooks', 'status' => 'active', 'primary_provider_id' => $danielle->id,
            'date_of_birth' => fake()->dateTimeBetween('-45 years', '-30 years'), 'referral_source' => 'psychology_today',
        ]))->all();

        DB::transaction(function () use ($jordan, $taylor, $danielle, $online, $couples, $bookedBy) {
            $group = ClientGroup::create(['kind' => ClientGroupKind::Couple, 'primary_patient_id' => $jordan->id]);
            $group->addPeople([$jordan->id, $taylor->id]);

            foreach ([-4, -2, 0, 2] as $weekOffset) {
                $startsAt = $this->firstFreeHour($danielle, CarbonImmutable::now(self::TIMEZONE)->startOfWeek()->addWeeks($weekOffset)->addDays(2));
                $held = $startsAt->isPast();
                Appointment::create([
                    'patient_id' => $jordan->id, 'client_group_id' => $group->id, 'provider_id' => $danielle->id, 'location_id' => $online->id,
                    'appointment_type_id' => $couples->id, 'visit_mode' => VisitMode::Telehealth,
                    'starts_at' => $startsAt->utc(), 'ends_at' => $startsAt->addMinutes(self::SESSION_MINUTES)->utc(),
                    'booked_by_type' => Actor::Staff, 'created_by_user_id' => $bookedBy->id,
                    'status' => $held ? AppointmentStatus::Completed : AppointmentStatus::Confirmed,
                    'confirmed_at' => $startsAt->subDay()->utc(), 'confirmation_method' => ConfirmationMethod::Link,
                    'completed_at' => $held ? $startsAt->addMinutes(self::SESSION_MINUTES)->utc() : null,
                ]);
            }
        });
    }

    /**
     * What Danielle finds in the inbox on day one: the calls and texts Pulse took for her. Every
     * person and number is fictional; the clinic's wording is hers (911, 988, 24 hours, UT and CA).
     *
     * @param  Collection<int, Patient>  $clients
     */
    private function inbox(Collection $clients, AppointmentType $intake, Provider $danielle, Location $online): void
    {
        $desk = WorkQueue::frontDesk();
        $crisisClient = $clients->get(3);
        $lateCanceller = $clients->get(5);

        $calls = [
            // [patient, number, priority, reason, rule, summary, minutes ago, lines]
            [$crisisClient, '+18015550142', TaskPriority::Stat, HandoffReason::RedFlag, 'Suicide or self-harm', 'Client said they don\'t see the point anymore. 988 given; they agreed to text 988 and asked Danielle to call.', 25, [
                ['patient', "I can't do this anymore. I don't really see the point of anything."],
                ['agent', "I'm really glad you called and told me. I'm an automated assistant, so I can't counsel you, but I want you to get support right now. Please call or text 988, the Suicide and Crisis Lifeline. If you're in danger, call 911."],
                ['agent', "I'm letting Danielle know right away. Is this the best number for her to call you back?"],
                ['patient', 'Yes, this number. I will text 988.'],
                ['agent', 'Thank you. Danielle will reach out. Please stay with 988 until she does.'],
            ]],
            [null, '+15125550119', TaskPriority::High, HandoffReason::PatientRequest, null, 'Lives in Texas and wants therapy. Told them therapy is for Utah and California residents; they\'d like to hear about coaching.', 70, [
                ['patient', "Hi, I'm in Austin and I'm looking for a therapist for anxiety and burnout."],
                ['agent', 'Thanks for reaching out. The Wise Mind Group offers therapy to people who are in Utah or California during sessions. Elijah offers coaching, which is not therapy, to people anywhere.'],
                ['patient', "Coaching might work. Can someone tell me more about how it's different?"],
                ['agent', "Of course. I'll have the clinic call you back to talk it through. What name should they ask for?"],
                ['patient', 'Morgan.'],
            ]],
            [$lateCanceller, '+14155550133', TaskPriority::Normal, HandoffReason::NeverAutomate, 'Billing disputes, records and legal requests', 'Cancelled tomorrow\'s session (under 24 hours); asks whether the fee can be waived for a family emergency.', 140, [
                ['patient', 'I need to cancel tomorrow at ten, my father is in the hospital.'],
                ['agent', "I'm sorry to hear that. I've cancelled tomorrow's session. Because it's within 24 hours, the clinic's policy is that the full fee applies, but Danielle can make exceptions for emergencies."],
                ['patient', 'Can you ask her to waive it?'],
                ['agent', "I can't decide that, but I'll pass it to Danielle so she can get back to you."],
            ]],
        ];

        foreach ($calls as [$patient, $number, $priority, $reason, $rule, $summary, $minutesAgo, $lines]) {
            $patient?->phones()->first()->update(['number' => $number]);   // a client calls from the phone on their chart
            $task = Task::create([
                'task_type' => TaskType::AgentHandoff, 'work_queue_id' => $desk->id, 'title' => $summary, 'patient_id' => $patient?->id,
                'callback_phone' => $number, 'callback_phone_hash' => BlindIndex::phone($number), 'status' => TaskStatus::Open, 'priority' => $priority,
                'due_at' => $priority === TaskPriority::Stat ? now()->subMinutes($minutesAgo) : now()->addHours(3), 'created_by_type' => Actor::Agent, 'created_at' => now()->subMinutes($minutesAgo),
            ]);
            $call = AgentConversation::create([
                'patient_id' => $patient?->id, 'channel' => Channel::Voice, 'direction' => Direction::Inbound, 'status' => 'ended', 'outcome' => 'handed_off',
                'caller_phone_hash' => BlindIndex::phone($number), 'caller_name' => $patient ? null : 'Morgan', 'llm_model' => 'demo',
                'summary' => $summary, 'created_at' => now()->subMinutes($minutesAgo + 4), 'ended_at' => now()->subMinutes($minutesAgo),
            ]);
            foreach ($lines as [$speaker, $content]) {
                $call->messages()->create(['speaker' => $speaker, 'content' => $content]);
            }
            AgentHandoff::create(['agent_conversation_id' => $call->id, 'task_id' => $task->id, 'handoff_mode' => HandoffMode::Callback, 'reason_code' => $reason, 'agent_escalation_rule_id' => $rule ? AgentEscalationRule::where('name', $rule)->value('id') : null]);
        }

        // A new client Pulse booked for an intake: it waits for Danielle's approval, with the call that led to it.
        $newClient = Patient::factory()->for($clients->first()->organization)->create(['first_name' => 'Avery', 'last_name' => 'Collins', 'date_of_birth' => '1988-06-14', 'status' => 'active', 'referral_source' => 'psychology_today']);

        // Two people who reached out this week and haven't booked: Clients → Journey → New inquiries.
        foreach ([['Riley', 'Nguyen', 'search', 2], ['Casey', 'Morgan', 'another_provider', 5]] as [$first, $last, $source, $daysAgo]) {
            Patient::factory()->for($clients->first()->organization)->create([
                'first_name' => $first, 'last_name' => $last, 'status' => 'active', 'referral_source' => $source,
                'date_of_birth' => fake()->dateTimeBetween('-50 years', '-28 years'), 'created_at' => now()->subDays($daysAgo),
            ]);
        }
        $newClient->addresses()->create(['address_type' => 'home', 'state' => 'UT', 'is_primary' => true]);
        $startsAt = $this->firstFreeHour($danielle, CarbonImmutable::now(self::TIMEZONE)->next(CarbonImmutable::TUESDAY));
        $when = $startsAt->format('l \\a\\t g A');
        $intakeCall = AgentConversation::create([
            'patient_id' => $newClient->id, 'channel' => Channel::Voice, 'direction' => Direction::Inbound, 'status' => 'ended', 'outcome' => 'booked', 'llm_model' => 'demo',
            'caller_phone_hash' => $newClient->phones()->value('number_hash'), 'summary' => 'New client, attorney in Salt Lake City, burnout and chronic back pain. Booked an intake; waits for approval.',
            'created_at' => now()->subMinutes(50), 'ended_at' => now()->subMinutes(45),
        ]);
        $intakeCall->identityVerifications()->create(['patient_id' => $newClient->id, 'method' => 'name_and_dob', 'is_successful' => true, 'risk_signals' => []]);   // name and birth date given on the call
        foreach ([
            ['patient', "Hi, I'm an attorney in Salt Lake and I've been dealing with burnout and back pain. A friend said Danielle works with pain."],
            ['agent', "Thanks for calling The Wise Mind Group. I'm the clinic's automated assistant. Danielle does work with chronic pain and burnout. Are you in Utah or California?"],
            ['patient', 'Utah.'],
            ['agent', 'Great. May I have your full name and date of birth?'],
            ['patient', 'Avery Collins, June 14, 1988.'],
            ['agent', "Thank you, Avery. Danielle has an intake session open {$when}, online. Would that work?"],
            ['patient', 'Yes, that works.'],
            ['agent', "You're requested for {$when}. Danielle confirms new clients herself, and you'll get a text once it's confirmed."],
        ] as [$speaker, $content]) {
            $intakeCall->messages()->create(['speaker' => $speaker, 'content' => $content]);
        }
        $request = Appointment::create([
            'patient_id' => $newClient->id, 'provider_id' => $danielle->id, 'location_id' => $online->id, 'appointment_type_id' => $intake->id,
            'visit_mode' => VisitMode::Telehealth, 'starts_at' => $startsAt->utc(), 'ends_at' => $startsAt->addMinutes(60)->utc(),
            'status' => AppointmentStatus::Requested, 'booked_by_type' => Actor::Agent, 'agent_conversation_id' => $intakeCall->id,
            'patient_note' => 'Burnout and chronic back pain; heard Danielle works with pain.',
        ]);
        app(VisitRequestTask::class)->open($request, Actor::Agent, now()->addHours(8));

        // A client texted the clinic's number this morning.
        $texter = $clients->get(8);
        $texter->phones()->update(['can_receive_sms' => true]);
        $number = $texter->phones()->value('number');
        $textTask = Task::create([
            'task_type' => TaskType::Callback, 'work_queue_id' => $desk->id, 'patient_id' => $texter->id, 'title' => 'Texted the clinic',
            'callback_phone' => $number, 'callback_phone_hash' => BlindIndex::phone($number), 'status' => TaskStatus::Open, 'priority' => TaskPriority::High,
            'due_at' => now()->addHours(2), 'created_by_type' => Actor::System, 'created_at' => now()->subMinutes(15),
        ]);
        foreach (['Hi Danielle, can we do 90 minutes next week instead of the usual hour?', 'Any day after 2 works for me.'] as $i => $body) {
            PatientMessage::create([
                'patient_id' => $texter->id, 'task_id' => $textTask->id, 'direction' => Direction::Inbound, 'channel' => Channel::Sms, 'author_type' => MessageAuthor::Patient,
                'body' => $body, 'status' => MessageStatus::Received, 'external_message_id' => "trial-{$i}", 'sent_at' => now()->subMinutes(15 - $i * 2), 'triaged_at' => now(),
            ]);
        }
    }

    /** The first hour of Danielle's week, from `$day` on, with no session in it. */
    private function firstFreeHour(Provider $danielle, CarbonImmutable $day): CarbonImmutable
    {
        for ($offset = 0; $offset < 14; $offset++) {
            $date = $day->addDays($offset);
            if (! in_array($date->dayOfWeekIso, [1, 2, 3, 4], true)) {
                continue;
            }
            foreach (self::THERAPY_HOURS as $hour) {
                $at = $date->setTimeFromTimeString($hour);
                if (! Appointment::where('provider_id', $danielle->id)->where('starts_at', $at->utc())->exists()) {
                    return $at;
                }
            }
        }

        return $day->setTime(17, 0);
    }
}
