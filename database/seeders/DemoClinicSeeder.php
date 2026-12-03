<?php

namespace Database\Seeders;

use App\Actions\Access\InstallSystemRoles;
use App\Actions\Appointments\VisitRequestTask;
use App\Actions\Settings\InstallDefaultConstants;
use App\Actions\Settings\InstallDefaultEscalationRules;
use App\Enums\Actor;
use App\Enums\AllowedVisitMode;
use App\Enums\AppointmentCategory;
use App\Enums\AppointmentStatus;
use App\Enums\BlockType;
use App\Enums\CancellationParty;
use App\Enums\CheckInMethod;
use App\Enums\ConfirmationMethod;
use App\Enums\HandoffMode;
use App\Enums\HandoffReason;
use App\Enums\SubscriptionStatus;
use App\Enums\TaskOutcome;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Enums\UsageMetric;
use App\Enums\VisitMode;
use App\Models\AgentConversation;
use App\Models\AgentEscalationRule;
use App\Models\AgentHandoff;
use App\Models\Appointment;
use App\Models\AppointmentType;
use App\Models\Location;
use App\Models\LocationClosure;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Patient;
use App\Models\Plan;
use App\Models\Provider;
use App\Models\ProviderAbsence;
use App\Models\Role;
use App\Models\ScheduleTemplate;
use App\Models\Subscription;
use App\Models\Task;
use App\Models\UsageRecord;
use App\Models\User;
use App\Models\WorkQueue;
use App\Services\AvailabilityService;
use App\Support\BlindIndex;
use App\Support\Npi;
use App\Support\Scheduling\UsHolidays;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

/**
 * A fake clinic to try everything on: Sunrise Family Clinic with two locations, four providers,
 * a staff account for every role, ~200 patients and four weeks of appointments (two past, two ahead).
 * A few more clinics in different subscription states fill the platform console.
 *
 * Synthetic data only. Run on an empty database: php artisan migrate:fresh --seed
 * Every demo account's password is "password".
 */
class DemoClinicSeeder extends Seeder
{
    private const PASSWORD = 'password';

    private const TIMEZONE = 'America/New_York';

    /** Working hours of every provider, in clinic time: [start, end] (lunch 12–13). */
    private const SESSIONS = [['09:00', '12:00'], ['13:00', '17:00']];

    private const SLOT_MINUTES = 30;

    /** Percent of slots that are booked. */
    private const FILL_PERCENT = 65;

    /** @var list<array{string, string, string}> email, role, name of each demo login (printed at the end) */
    private array $logins = [];

    public function run(): void
    {
        (new InstallSystemRoles)->handle();
        $this->call(PlanSeeder::class);

        $this->sunriseClinic();
        $this->otherClinics();

        $this->command?->table(['Email', 'Role', 'Name'], $this->logins);
        $this->command?->info('Every demo password: '.self::PASSWORD);
    }

    private function sunriseClinic(): void
    {
        $clinic = Organization::create([
            'name' => 'Sunrise Family Clinic',
            'legal_name' => 'Sunrise Family Clinic, PLLC',
            'timezone' => self::TIMEZONE,
        ]);
        $clinic->offerSpecialty('primary_care');
        app(TenantContext::class)->organizationId = $clinic->id;
        (new InstallDefaultConstants)->handle($clinic);
        (new InstallDefaultEscalationRules)->handle($clinic);

        $main = Location::create(['name' => 'Main office', 'address_line1' => '120 Sunrise Ave', 'city' => 'Raleigh', 'state' => 'NC', 'postal_code' => '27601', 'phone' => '(919) 555-0100', 'timezone' => self::TIMEZONE]);
        $westside = Location::create(['name' => 'Westside', 'address_line1' => '48 Oak Park Dr', 'city' => 'Raleigh', 'state' => 'NC', 'postal_code' => '27607', 'phone' => '(919) 555-0140', 'timezone' => self::TIMEZONE]);

        $this->member($clinic, 'Dana Brooks', 'admin@sunrise.test', InstallSystemRoles::CLINIC_ADMIN);
        $frontDesk = $this->member($clinic, 'Leo Martinez', 'frontdesk@sunrise.test', 'front_desk');
        $this->member($clinic, 'Priya Shah', 'ma@sunrise.test', 'medical_assistant');
        $this->member($clinic, 'Owen Clarke', 'billing@sunrise.test', 'billing');

        $providers = collect([
            ['Maya', 'Rivera', 'MD', 'mrivera@sunrise.test', '#2EC4B6', [$main]],
            ['James', 'Okafor', 'DO', 'jokafor@sunrise.test', '#3B82F6', [$main]],
            ['Sarah', 'Kim', 'NP', 'skim@sunrise.test', '#7C5CFF', [$westside]],
            ['Daniel', 'Price', 'PA', 'dprice@sunrise.test', '#FF6B81', [$westside, $main]],
        ])->map(function (array $row) use ($clinic) {
            [$first, $last, $credential, $email, $color, $locations] = $row;
            $user = $this->member($clinic, "{$first} {$last}, {$credential}", $email, 'provider');

            $provider = Provider::create([
                'user_id' => $user->id, 'first_name' => $first, 'last_name' => $last, 'credential_suffix' => $credential,
                'discipline' => 'family_medicine', 'npi' => Npi::complete(fake()->unique()->numerify('1########')), 'color' => $color,
            ]);
            $provider->locations()->attach(collect($locations)->mapWithKeys(fn (Location $location) => [$location->id => ['organization_id' => $clinic->id]]));

            return $provider->setRelation('locations', collect($locations));
        });

        $types = collect([
            ['New patient visit', 'NEW', AppointmentCategory::NewPatient, AllowedVisitMode::InPerson, '#3B82F6'],
            ['Follow-up', 'FU', AppointmentCategory::FollowUp, AllowedVisitMode::Either, '#2EC4B6'],
            ['Annual physical', 'PE', AppointmentCategory::Annual, AllowedVisitMode::InPerson, '#7C5CFF'],
            ['Same-day sick visit', 'SICK', AppointmentCategory::SameDay, AllowedVisitMode::Either, '#F59E0B'],
        ])->map(function (array $row) use ($clinic, $providers) {
            $type = AppointmentType::create([
                'name' => $row[0], 'code' => $row[1], 'category' => $row[2], 'allowed_visit_mode' => $row[3], 'color' => $row[4],
                'default_duration_minutes' => self::SLOT_MINUTES, 'can_patient_book' => in_array($row[1], ['NEW', 'FU'], true),
            ]);
            $type->providers()->attach($providers->pluck('id')->mapWithKeys(fn (int $id) => [$id => ['organization_id' => $clinic->id]]));

            return $type;
        });

        $this->workingWeeks($providers);

        $patients = Patient::factory(200)->for($clinic)->create()->where('status', '!=', 'deceased')->values();

        $this->appointments($clinic, $providers, $types, $patients, $frontDesk);

        $this->timeOff($providers);   // first: the visit left waiting for approval is one that can be kept
        $this->duplicateChart($patients->first());
        $this->inbox($patients);

        $this->subscribe($clinic, 'growth', SubscriptionStatus::Active, seats: 4);
        $this->usageHistory($clinic);

        app(TenantContext::class)->organizationId = null;
    }

    /** A patient who booked again with a typo in their first name: one possible duplicate to look at (Patients). */
    private function duplicateChart(Patient $patient): void
    {
        $twin = Patient::factory()->create([
            'organization_id' => $patient->organization_id, 'first_name' => $patient->first_name.'e', 'last_name' => $patient->last_name, 'date_of_birth' => $patient->date_of_birth,
        ]);
        $twin->phones->each->update(['number' => $patient->phones->first()->number]);
    }

    /**
     * The year's usual holidays (the ones still ahead), and one provider off from next Wednesday, over visits
     * already booked: the Time off page shows them to be moved.
     *
     * @param  Collection<int, Provider>  $providers
     */
    private function timeOff(Collection $providers): void
    {
        $today = now()->toDateString();
        collect(UsHolidays::for((int) now()->format('Y')))
            ->whereIn('key', ['thanksgiving', 'after_thanksgiving', 'christmas', 'new_years_eve'])
            ->filter(fn (array $day) => $day['date'] >= $today)
            ->each(fn (array $day) => LocationClosure::create(['name' => $day['name'], 'starts_on' => $day['date'], 'ends_on' => $day['date']]));

        $nextWeek = CarbonImmutable::now(Organization::current()->timezone)->next(CarbonImmutable::WEDNESDAY);   // whole days in the clinic's time
        ProviderAbsence::create([
            'provider_id' => $providers->first()->id, 'reason' => 'Conference',
            'starts_at' => $nextWeek->startOfDay(), 'ends_at' => $nextWeek->addDays(2)->startOfDay(),
        ]);
    }

    /**
     * What a morning's inbox looks like: a crisis call Pulse handed over, a caller who asked for a
     * person, and a visit someone requested online.
     *
     * @param  Collection<int, Patient>  $patients
     */
    private function inbox(Collection $patients): void
    {
        $desk = WorkQueue::frontDesk();
        // [priority, reason, rule, from, summary, calls (each a list of lines), minutes ago, tries that didn't reach them]
        $callers = [
            [TaskPriority::Stat, HandoffReason::RedFlag, 'Suicide or self-harm', '+19195550188', 'Said they did not want to be here anymore. 988 script read; caller said they would text 988.', [[
                ['patient', "I just don't want to be here anymore."],
                ['agent', "Thank you for telling me. I'm really glad you reached out, and I want you to get support right now. Please call or text 988, the Suicide and Crisis Lifeline. I'm letting the clinic know right away. What's the best number to reach you?"],
                ['patient', 'This number. I will text 988.'],
            ]], 35, 0],
            [TaskPriority::High, HandoffReason::PatientRequest, null, '+19195550123', 'Wants to talk with Dr. Rivera about switching session times.', [[
                ['patient', 'Can I talk to Dr. Rivera about moving my sessions?'],
                ['agent', "I'll ask the clinic to call you back today."],
            ], [
                ['patient', 'Hi, I called earlier about my session times. Nobody called me yet.'],
                ['agent', "I'm sorry for the wait. I've added this to your earlier message so the clinic sees both."],
            ]], 150, 0],
            [TaskPriority::Normal, HandoffReason::IdentityFailed, null, '+19195550160', "Couldn't confirm who they are; wants to move Friday's visit.", [[
                ['patient', 'I need to move my Friday appointment.'],
                ['agent', "I couldn't confirm your details, so I'll have someone from the clinic call you back."],
            ]], 200, 1],
            [TaskPriority::Normal, HandoffReason::PatientRequest, null, '+19195550174', 'Asking whether the clinic takes their new insurance.', [[
                ['patient', 'Do you take Aetna? I just switched.'],
                ['agent', "Good question for the front desk. I'll have them call you back."],
            ]], 20, 0],
        ];

        // the caller asking about session times is a patient who allows texts, so "Text times" can be tried
        $knownCaller = $patients->first();
        $knownCaller->phones()->update(['can_receive_sms' => true]);

        // the caller Pulse couldn't verify gave a name that matches a chart on the number they called
        // from: the inbox suggests that chart for a person to confirm. The insurance caller isn't on file.
        $likelyCaller = $patients->get(1);
        $likelyCaller->primaryPhone->update(['number' => '+19195550160']);
        $saidNames = ['+19195550160' => "{$likelyCaller->first_name} {$likelyCaller->last_name}", '+19195550174' => 'Morgan Ellis'];

        foreach ($callers as [$priority, $reason, $ruleName, $phone, $summary, $calls, $minutesAgo, $missedTries]) {
            $task = Task::create([
                'task_type' => TaskType::AgentHandoff, 'work_queue_id' => $desk->id, 'title' => $summary,
                'patient_id' => $phone === '+19195550123' ? $knownCaller->id : null,
                'callback_phone' => $phone, 'callback_phone_hash' => BlindIndex::phone($phone),
                'status' => $missedTries ? TaskStatus::Waiting : TaskStatus::Open, 'priority' => $priority,
                'due_at' => match (true) {
                    $missedTries > 0 => now()->addMinutes(90),
                    $priority === TaskPriority::Stat => now()->subMinutes($minutesAgo - 5),
                    default => now()->addHours(3)->subMinutes($minutesAgo),
                },
                'created_by_type' => Actor::Agent, 'created_at' => now()->subMinutes($minutesAgo),
            ]);

            foreach ($calls as $index => $lines) {
                $conversation = AgentConversation::create([
                    'channel' => 'voice', 'direction' => 'inbound', 'status' => 'ended', 'ended_at' => now()->subMinutes($minutesAgo - $index * 60), 'outcome' => 'handed_off', 'llm_model' => 'demo',
                    'caller_phone_hash' => BlindIndex::phone($phone), 'caller_name' => $saidNames[$phone] ?? null,
                ]);
                foreach ($lines as [$speaker, $content]) {
                    $conversation->messages()->create(['speaker' => $speaker, 'content' => $content]);
                }
                AgentHandoff::create(['agent_conversation_id' => $conversation->id, 'task_id' => $task->id, 'handoff_mode' => HandoffMode::Callback, 'reason_code' => $reason, 'agent_escalation_rule_id' => $ruleName ? AgentEscalationRule::where('name', $ruleName)->value('id') : null]);
            }

            for ($try = 0; $try < $missedTries; $try++) {
                $task->attempts()->create(['outcome' => TaskOutcome::NoAnswer, 'created_at' => now()->subMinutes(30)]);
            }
        }

        // a time the provider really works there (the demo books some visits off their schedule), so it can be approved
        Appointment::where('status', AppointmentStatus::Confirmed)->where('starts_at', '>', now()->addDays(2))->orderBy('starts_at')->limit(50)->get()
            ->first(fn (Appointment $visit) => app(AvailabilityService::class)->whyNotOpen($visit) === null)
            ?->update(['status' => AppointmentStatus::Requested, 'booked_by_type' => Actor::PatientLink, 'confirmed_at' => null, 'confirmation_method' => null, 'patient_note' => 'First time in therapy, a bit nervous.']);

        // each visit waiting for approval is a request in the inbox, answered within a day
        Appointment::where('status', AppointmentStatus::Requested)->get()
            ->each(fn (Appointment $visit) => app(VisitRequestTask::class)->open($visit, $visit->booked_by_type, now()->addDay()->min($visit->starts_at)));
    }

    /**
     * Each provider's regular week at their first location: Monday to Friday, 8 to 5, lunch at noon.
     *
     * @param  Collection<int, Provider>  $providers
     */
    private function workingWeeks(Collection $providers): void
    {
        foreach ($providers as $provider) {
            $template = ScheduleTemplate::create([
                'provider_id' => $provider->id, 'location_id' => $provider->locations->first()->id,
                'name' => 'Regular week', 'starts_on' => now()->subMonths(3)->startOfMonth()->toDateString(),
            ]);

            foreach (range(1, 5) as $day) {
                $template->blocks()->createMany([
                    ['day_of_week' => $day, 'start_time' => '08:00', 'end_time' => '12:00', 'block_type' => BlockType::Open, 'can_patient_book' => true],
                    ['day_of_week' => $day, 'start_time' => '12:00', 'end_time' => '13:00', 'block_type' => BlockType::NonBookable, 'label' => 'Lunch', 'can_agent_book' => false],
                    ['day_of_week' => $day, 'start_time' => '13:00', 'end_time' => '17:00', 'block_type' => BlockType::Open, 'can_patient_book' => true],
                ]);
            }
        }
    }

    /**
     * Two weeks back and two weeks ahead, every weekday, every provider: past visits completed
     * (a few no-shows and cancellations), today in progress, the future confirmed or awaiting approval.
     *
     * @param  Collection<int, Provider>  $providers
     * @param  Collection<int, AppointmentType>  $types
     * @param  Collection<int, Patient>  $patients
     */
    private function appointments(Organization $clinic, Collection $providers, Collection $types, Collection $patients, User $frontDesk): void
    {
        $now = CarbonImmutable::now(self::TIMEZONE);
        $conversations = AgentConversation::factory(20)->create(['organization_id' => $clinic->id]);

        foreach (range(-14, 14) as $offset) {
            $day = $now->startOfDay()->addDays($offset);
            if ($day->isWeekend()) {
                continue;
            }

            foreach ($providers as $provider) {
                foreach ($this->slots($day) as $startsAt) {
                    if (! fake()->boolean(self::FILL_PERCENT)) {
                        continue;
                    }

                    $byAgent = fake()->boolean(35);
                    $type = $types->random();
                    $status = $this->statusFor($startsAt, $now);

                    Appointment::create([
                        'patient_id' => $patients->random()->id,
                        'provider_id' => $provider->id,
                        'location_id' => $provider->locations->random()->id,
                        'appointment_type_id' => $type->id,
                        'visit_mode' => $type->allowed_visit_mode === AllowedVisitMode::Either && fake()->boolean(25) ? VisitMode::Telehealth : VisitMode::InPerson,
                        'starts_at' => $startsAt->utc(),
                        'ends_at' => $startsAt->addMinutes(self::SLOT_MINUTES)->utc(),
                        'booked_by_type' => $byAgent ? Actor::Agent : Actor::Staff,
                        'agent_conversation_id' => $byAgent ? $conversations->random()->id : null,
                        'created_by_user_id' => $byAgent ? null : $frontDesk->id,
                        ...$this->statusColumns($status, $startsAt),
                    ]);
                }
            }
        }
    }

    /** @return list<CarbonImmutable> slot start times of one day */
    private function slots(CarbonImmutable $day): array
    {
        $slots = [];
        foreach (self::SESSIONS as [$from, $to]) {
            for ($time = $day->setTimeFromTimeString($from); $time < $day->setTimeFromTimeString($to); $time = $time->addMinutes(self::SLOT_MINUTES)) {
                $slots[] = $time;
            }
        }

        return $slots;
    }

    private function statusFor(CarbonImmutable $startsAt, CarbonImmutable $now): AppointmentStatus
    {
        if ($startsAt->isAfter($now)) {
            return fake()->randomElement([...array_fill(0, 12, AppointmentStatus::Confirmed), AppointmentStatus::Cancelled]); // staff bookings are confirmed; requests come from Pulse or online
        }

        if ($startsAt->isSameDay($now) && $startsAt->diffInMinutes($now) < 60) {
            return AppointmentStatus::CheckedIn;
        }

        return fake()->randomElement([...array_fill(0, 16, AppointmentStatus::Completed), AppointmentStatus::NoShow, AppointmentStatus::Cancelled]);
    }

    /** @return array<string, mixed> the columns each status requires */
    private function statusColumns(AppointmentStatus $status, CarbonImmutable $startsAt): array
    {
        $confirmed = ['confirmed_at' => $startsAt->subDays(2)->utc(), 'confirmation_method' => fake()->randomElement(ConfirmationMethod::cases())];

        return ['status' => $status, ...match ($status) {
            AppointmentStatus::Confirmed, AppointmentStatus::NoShow => $confirmed,
            AppointmentStatus::CheckedIn => [...$confirmed, 'checked_in_at' => $startsAt->subMinutes(10)->utc(), 'check_in_method' => CheckInMethod::FrontDesk],
            AppointmentStatus::Completed => [...$confirmed, 'checked_in_at' => $startsAt->subMinutes(10)->utc(), 'check_in_method' => CheckInMethod::FrontDesk, 'completed_at' => $startsAt->addMinutes(self::SLOT_MINUTES)->utc()],
            AppointmentStatus::Cancelled => ['cancelled_at' => $startsAt->subDay()->utc(), 'cancelled_by_party' => CancellationParty::Patient, 'cancellation_reason' => fake()->randomElement(['patient_request', 'patient_sick', 'schedule_conflict', 'transportation'])],
            default => [],
        }];
    }

    /** More clinics for the platform console, one per subscription state. No patients. */
    private function otherClinics(): void
    {
        $clinics = [
            ['Lakeside Pediatrics', 'pediatrics', 'starter', SubscriptionStatus::Trialing, 2],
            ['Harbor Internal Medicine', 'primary_care', 'practice', SubscriptionStatus::PastDue, 6],
            ['Maple Street Dermatology', 'dermatology', 'growth', SubscriptionStatus::Active, 3],
            ['Pine Valley Urgent Care', 'primary_care', 'starter', SubscriptionStatus::Cancelled, 2],
        ];

        foreach ($clinics as [$name, $specialty, $plan, $status, $seats]) {
            $clinic = Organization::create(['name' => $name, 'timezone' => self::TIMEZONE]);
            $clinic->offerSpecialty($specialty);
            app(TenantContext::class)->organizationId = $clinic->id;
            (new InstallDefaultConstants)->handle($clinic);
            Location::create(['name' => 'Main office', 'timezone' => self::TIMEZONE]);
            $this->subscribe($clinic, $plan, $status, $seats);
            $this->usageHistory($clinic);
        }
        app(TenantContext::class)->organizationId = null;

        // The Sunrise admin also works at Lakeside, to try the clinic switcher.
        $lakeside = Organization::where('name', 'Lakeside Pediatrics')->sole();
        $admin = User::where('email', 'admin@sunrise.test')->sole();
        $this->addMembership($lakeside, $admin, InstallSystemRoles::CLINIC_ADMIN);
    }

    private function member(Organization $clinic, string $name, string $email, string $role): User
    {
        $user = User::create(['name' => $name, 'email' => $email, 'password' => self::PASSWORD, 'email_verified_at' => now()]);
        $this->addMembership($clinic, $user, $role);
        $this->logins[] = [$email, Role::whereNull('organization_id')->where('slug', $role)->value('name'), $name];

        return $user;
    }

    private function addMembership(Organization $clinic, User $user, string $role): void
    {
        $membership = OrganizationUser::create(['organization_id' => $clinic->id, 'user_id' => $user->id, 'is_active' => true, 'joined_at' => now()->subMonths(3)]);
        $membership->roles()->attach(Role::whereNull('organization_id')->where('slug', $role)->value('id'), ['organization_id' => $clinic->id]);
    }

    private function subscribe(Organization $clinic, string $planCode, SubscriptionStatus $status, int $seats): void
    {
        $plan = Plan::where('code', $planCode)->sole();
        $start = today()->subDays(fake()->numberBetween(1, 25));

        Subscription::create([
            'organization_id' => $clinic->id,
            'plan_id' => $plan->id,
            'status' => $status,
            'provider_seats' => $seats,
            'trial_ends_on' => $status === SubscriptionStatus::Trialing ? today()->addDays(3) : null,
            'current_period_starts_on' => $start,
            'current_period_ends_on' => $status === SubscriptionStatus::Trialing ? today()->addDays(3) : $start->copy()->addMonth(),
            'cancelled_at' => $status === SubscriptionStatus::Cancelled ? now()->subDays(5) : null,
            'cancellation_reason' => $status === SubscriptionStatus::Cancelled ? 'Went back to their old system' : null,
        ]);
    }

    /** Six months of AI minutes and texts, growing a little each month. */
    private function usageHistory(Organization $clinic): void
    {
        foreach (range(5, 0) as $monthsAgo) {
            foreach ([[UsageMetric::AiMinutes, 300, 900], [UsageMetric::SmsSegments, 500, 1400]] as [$metric, $min, $max]) {
                UsageRecord::create([
                    'organization_id' => $clinic->id,
                    'metric' => $metric,
                    'month_starts_on' => now()->startOfMonth()->subMonths($monthsAgo),
                    'quantity' => (int) (fake()->numberBetween($min, $max) * (1 - $monthsAgo * 0.08)),
                ]);
            }
        }
    }
}
