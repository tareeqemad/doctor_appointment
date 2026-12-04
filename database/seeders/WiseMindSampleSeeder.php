<?php

namespace Database\Seeders;

use App\Actions\Appointments\VisitRequestTask;
use App\Actions\Forms\SaveFormAnswers;
use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use App\Enums\CancellationParty;
use App\Enums\Channel;
use App\Enums\ConfirmationMethod;
use App\Enums\Direction;
use App\Enums\HandoffMode;
use App\Enums\HandoffReason;
use App\Enums\MessageAuthor;
use App\Enums\MessageStatus;
use App\Enums\PatientFormStatus;
use App\Enums\PatientGroupKind;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Enums\VisitMode;
use App\Models\AgentConversation;
use App\Models\AgentEscalationRule;
use App\Models\AgentHandoff;
use App\Models\Appointment;
use App\Models\AppointmentType;
use App\Models\DiagnosisCode;
use App\Models\FormTemplate;
use App\Models\Location;
use App\Models\Organization;
use App\Models\OrganizationSettings;
use App\Models\Patient;
use App\Models\PatientDiagnosis;
use App\Models\PatientForm;
use App\Models\PatientGroup;
use App\Models\PatientMessage;
use App\Models\ProgressNote;
use App\Models\Provider;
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

/**
 * Made-up clients for The Wise Mind Group, for development, screenshots and demos only (never on a real
 * server): two dozen fictional clients with their sessions, notes, a couple seen together, texts and
 * calls in the inbox, and completed forms. Runs after WiseMindClinicSeeder.
 */
class WiseMindSampleSeeder extends Seeder
{
    private const TIMEZONE = 'America/Denver';

    /** Danielle's week: Monday to Thursday, sessions on the hour. */
    private const THERAPY_HOURS = ['09:00', '10:00', '11:00', '13:00', '14:00', '15:00', '16:00'];

    /** Referral sources, in turn, for the made-up clients (null: never asked). */
    private const REFERRALS = ['psychology_today', 'psychology_today', 'another_provider', 'friend_family', 'psychology_today', 'search', 'current_client', null];

    /** The client (by position) who finished treatment six weeks ago: Journey → Ended care. */
    private const FINISHED = 16;

    /** Clients (by position) whose sessions stopped five weeks ago: due a follow-up. */
    private const DRIFTED_OFF = [17, 18];

    /** Elijah's coaching clients, one hour each (Tuesday and Thursday afternoons). */
    private const COACHING_HOURS = [[2, '13:00'], [2, '14:00'], [4, '13:00'], [4, '14:00']];

    private const SESSION_MINUTES = 60;

    public function run(): void
    {
        abort_if(app()->isProduction(), 500, 'Made-up clients never go on a real server.');
        $clinic = Organization::where('name', WiseMindClinicSeeder::NAME)->firstOrFail();
        app(TenantContext::class)->enter($clinic->id);

        $danielle = Provider::where('first_name', 'Danielle')->firstOrFail();
        $elijah = Provider::where('first_name', 'Elijah')->firstOrFail();
        $danielleUser = $danielle->user;
        $online = Location::firstOrFail();
        $types = AppointmentType::all()->keyBy('code')->all();
        AgentEscalationRule::query()->update(['approved_at' => now(), 'approved_by_user_id' => $danielleUser->id]);   // so Pulse's screens show as they will once she approves
        OrganizationSettings::current()->update(['notes_from' => now()->subWeeks(4)->toDateString()]);

        $clients = Patient::factory(24)->for($clinic)->create(['status' => 'active', 'date_of_birth' => fn () => fake()->dateTimeBetween('-60 years', '-25 years')]);   // adults, working professionals
        $clients->each(fn (Patient $client, int $index) => $client->addresses()->create(['address_type' => 'home', 'state' => $index % 3 === 0 ? 'CA' : 'UT', 'is_primary' => true]));
        $clients->each(fn (Patient $client, int $index) => $client->update([
            'primary_provider_id' => ($index >= 20 ? $elijah : $danielle)->id,   // the last four coach with Elijah
            'referral_source' => self::REFERRALS[$index % count(self::REFERRALS)],   // how a private-pay practice fills: mostly Psychology Today and word of mouth
        ]));
        $this->sessions($danielle, $elijah, $online, $types, $clients, $danielleUser);
        $this->couple($danielle, $online, $types['COUPLES'], $danielleUser);
        $this->notes($danielle, $danielleUser);
        $this->diagnoses($danielle, $danielleUser);
        $clients->get(self::FINISHED)->update(['status' => 'inactive', 'ended_care_on' => now()->subWeeks(6)->toDateString(), 'ended_care_reason' => 'finished_treatment']);
        $this->inbox($clients, $types['INTAKE'], $danielle, $online);
        $this->forms($clients);

        app(TenantContext::class)->organizationId = null;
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
     * The diagnoses Danielle gave her clients at their first session, by what they come for (the themes
     * of their notes): the first is primary. Coaching is not treatment, so Elijah's clients have none.
     */
    private function diagnoses(Provider $danielle, User $danielleUser): void
    {
        $byTheme = [['F43.22'], ['F43.23', 'Z63.0'], ['F43.81'], ['F41.1'], ['F43.22', 'Z63.8'], ['F43.23', 'Z73.0']];
        $codes = DiagnosisCode::whereIn('code', array_merge(...$byTheme))->pluck('id', 'code');
        $firstSessions = Appointment::query()->where('provider_id', $danielle->id)->where('status', AppointmentStatus::Completed)
            ->selectRaw('patient_id, min(starts_at) as first_at')->groupBy('patient_id')->pluck('first_at', 'patient_id');

        foreach ($firstSessions as $patientId => $firstAt) {
            $together = Patient::whereKey($patientId)->where('last_name', 'Brooks')->exists();   // the couple: what they come for together
            foreach ($together ? ['Z63.0'] : $byTheme[$patientId % count($byTheme)] as $i => $code) {
                PatientDiagnosis::create([
                    'patient_id' => $patientId, 'diagnosis_code_id' => $codes[$code], 'provider_id' => $danielle->id,
                    'is_primary' => $i === 0, 'diagnosed_on' => CarbonImmutable::parse($firstAt)->setTimezone(self::TIMEZONE)->toDateString(),
                    'created_by_user_id' => $danielleUser->id,
                ]);
            }
        }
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

    /** Jordan and Taylor did their forms before their first session together; one client still has one waiting. */
    private function forms(Collection $clients): void
    {
        FormTemplate::query()->update(['is_active' => true]);
        [$intake, $consent, $telehealth] = array_map(fn (string $name) => FormTemplate::with('latestVersion')->where('name', $name)->firstOrFail(), ['Client intake questionnaire', 'Informed consent for therapy', 'Telehealth consent']);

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
            $group = PatientGroup::create(['kind' => PatientGroupKind::Couple, 'primary_patient_id' => $jordan->id]);
            $group->addPeople([$jordan->id, $taylor->id]);

            foreach ([-4, -2, 0, 2] as $weekOffset) {
                $startsAt = $this->firstFreeHour($danielle, CarbonImmutable::now(self::TIMEZONE)->startOfWeek()->addWeeks($weekOffset)->addDays(2));
                $held = $startsAt->isPast();
                Appointment::create([
                    'patient_id' => $jordan->id, 'patient_group_id' => $group->id, 'provider_id' => $danielle->id, 'location_id' => $online->id,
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
