<?php

namespace Database\Seeders;

use App\Actions\Access\InstallSystemRoles;
use App\Actions\Forms\SaveFormTemplate;
use App\Actions\Settings\InstallDefaultConstants;
use App\Actions\Settings\InstallDefaultEscalationRules;
use App\Enums\AllowedVisitMode;
use App\Enums\AppointmentCategory;
use App\Enums\ApprovalPolicy;
use App\Enums\BlockType;
use App\Enums\SubscriptionStatus;
use App\Enums\TypeAudience;
use App\Models\AppointmentType;
use App\Models\FormTemplate;
use App\Models\Location;
use App\Models\Organization;
use App\Models\OrganizationPhoneNumber;
use App\Models\OrganizationSettings;
use App\Models\OrganizationUser;
use App\Models\Plan;
use App\Models\Provider;
use App\Models\Role;
use App\Models\ScheduleTemplate;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * The pilot clinic, The Wise Mind Group, ready for its trial: the clinic as its website describes it
 * (thewisemindgroup.com, read Dec 2026), and nothing made up. Danielle Szasz, LMFT (Utah and California),
 * clinical therapy online for adults in UT and CA, private pay; Elijah Szasz, Pain Reprocessing Therapy
 * coach (coaching, not therapy). Free consultation, 1-hour sessions, 2-hour intensives, 15-minute urgent
 * check-ins; 24-hour cancellation, 100% of the fee after that; "not a crisis service": 911 or 988.
 *
 * No clients, sessions, notes or texts: her clients come from SessionsHealth (Settings → Import). Not on
 * the site, so chosen here and hers to change in Settings: office hours, the consultation length (the site
 * says 15 and 20 minutes), and the wording of the starting intake forms (not in use until she reviews them).
 * Pulse's crisis rules wait for her approval (Settings → Pulse safety): a clinician signs those off.
 *
 * Danielle signs in at the clinic's published address with a temporary password, printed once, that she
 * replaces with her own at first sign-in (WISE_MIND_PASSWORD, development only, sets one that stays).
 * Elijah is on the calendar; he signs in once she invites him (Settings → Staff & roles). Who is texted in
 * a crisis is hers to set (Settings → Crisis alerts): it is saved only once a test text reached that phone.
 *
 * Made-up clients for screenshots and demos: WiseMindSampleSeeder (never on a real server).
 */
class WiseMindClinicSeeder extends Seeder
{
    public const NAME = 'The Wise Mind Group';

    private const TIMEZONE = 'America/Denver';

    /** How Danielle signs in: the clinic's published address (she can change it in her account). */
    private const EMAIL = 'hello@thewisemindgroup.com';

    public function run(): void
    {
        (new InstallSystemRoles)->handle();
        Plan::exists() || $this->call(PlanSeeder::class);   // on a new server, the plans come first

        $clinic = Organization::create(['name' => self::NAME, 'timezone' => self::TIMEZONE]);
        $clinic->offerSpecialty('behavioral_health');
        app(TenantContext::class)->enter($clinic->id);
        (new InstallDefaultConstants)->handle($clinic);
        (new InstallDefaultEscalationRules)->handle($clinic);

        $online = Location::create(['name' => 'Online (Utah & California)', 'phone' => '(415) 340-1340', 'timezone' => self::TIMEZONE]);
        OrganizationPhoneNumber::create(['number' => '+14153401340']);

        [$danielleUser, $danielleSignIn] = $this->staff($clinic, 'Danielle Szasz, LMFT', self::EMAIL, InstallSystemRoles::CLINIC_ADMIN);

        OrganizationSettings::current()->update([
            'late_cancel_hours' => 24,
            'notes_from' => today()->toDateString(),   // her notes before Vistora stay in SessionsHealth
            'note_format' => 'soap',
            'people_term' => 'client',   // a therapy practice: clients, not patients
            'visit_term' => 'session',   // and sessions, not visits
            'show_mrn' => false,         // she has never used record numbers
            'late_cancel_policy' => 'Cancelling with less than 24 hours\' notice, or not logging in within 15 minutes of the start, is charged 100% of the session fee.',
            'text_reply' => 'Thanks for your text. We typically respond within one business day. This is not a crisis service: if you are in danger, call 911, or call or text 988.',
        ]);

        $danielle = Provider::create([
            'user_id' => $danielleUser->id, 'first_name' => 'Danielle', 'last_name' => 'Szasz', 'credential_suffix' => 'LMFT',
            'discipline' => 'marriage_family_therapy', 'color' => '#2EC4B6',
        ]);
        $danielle->licenses()->createMany([['state' => 'UT', 'license_number' => '12426463-3902'], ['state' => 'CA', 'license_number' => '96675']]);
        $elijah = Provider::create(['first_name' => 'Elijah', 'last_name' => 'Szasz', 'credential_suffix' => 'PRT Coach', 'color' => '#7C5CFF']);
        foreach ([$danielle, $elijah] as $provider) {
            $provider->locations()->attach($online->id, ['organization_id' => $clinic->id]);
        }

        $this->visitTypes($clinic, $danielle, $elijah);
        $this->weeks($danielle, $elijah, $online);
        $this->startingForms();

        Subscription::create([
            'plan_id' => Plan::where('code', 'practice')->value('id'), 'status' => SubscriptionStatus::Trialing, 'provider_seats' => 2,
            'trial_ends_on' => today()->addDays(30), 'current_period_starts_on' => today(), 'current_period_ends_on' => today()->addDays(30),
        ]);
        app(TenantContext::class)->organizationId = null;

        $this->command?->info(self::NAME.": {$danielleSignIn}");
    }

    /**
     * Someone of the clinic who signs in, with their role. Their password is temporary (replaced with their
     * own at first sign-in) unless WISE_MIND_PASSWORD gives one (development).
     *
     * @return array{0: User, 1: string} the user, and how they sign in (printed once)
     */
    private function staff(Organization $clinic, string $name, string $email, string $role): array
    {
        $password = env('WISE_MIND_PASSWORD') ?: Str::password(16, symbols: false);
        $user = User::create(['name' => $name, 'email' => $email, 'password' => $password, 'email_verified_at' => now(), 'is_password_temporary' => ! env('WISE_MIND_PASSWORD')]);
        $membership = OrganizationUser::create(['organization_id' => $clinic->id, 'user_id' => $user->id, 'is_active' => true, 'joined_at' => now()]);
        $membership->roles()->attach(Role::whereNull('organization_id')->where('slug', $role)->value('id'), ['organization_id' => $clinic->id]);

        return [$user, "{$email} / {$password}".(env('WISE_MIND_PASSWORD') ? '' : ' (temporary: they choose their own at first sign-in)')];
    }

    /**
     * What each type is billed as. The fees are the practice's own to enter (Settings, Visit types); only the
     * free consultation's is known. An intensive, a short check-in and coaching have no code of their own here.
     *
     * @var array<string, array{procedure_code?: string, fee_cents?: int}>
     */
    public const BILLING = [
        'CONSULT' => ['fee_cents' => 0],
        'INTAKE' => ['procedure_code' => '90791'],
        'THERAPY' => ['procedure_code' => '90837'],
        'COUPLES' => ['procedure_code' => '90847'],
    ];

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
                'has_new_patient_forms' => $code !== 'CONSULT',   // a free consultation comes before they are a client: no intake forms yet
                ...self::BILLING[$code] ?? [],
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
     * Starting forms for her intake paperwork: a questionnaire and the consents she has new clients sign.
     * Sample wording, so not in use: she puts her own words in Settings → Intake forms and turns each on;
     * from then on it goes by itself to each new client.
     */
    private function startingForms(): void
    {
        $save = app(SaveFormTemplate::class);
        $field = fn (string $type, string $label, bool $required = false, array $options = [], ?string $help = null) => ['key' => Str::lower(Str::random(8)), 'type' => $type, 'label' => $label, 'help' => $help, 'required' => $required, 'options' => $options];

        $save->handle(new FormTemplate, ['name' => 'Client intake questionnaire', 'is_for_new_patients' => true, 'is_active' => false], [
            $field('text', 'A few questions before we meet, so our first session can start where it matters to you. Answer what you are comfortable with.'),
            $field('long', 'What brings you to therapy right now?', true),
            $field('long', 'What would you like to be different when we finish working together?'),
            $field('yes_no', 'Have you been in therapy before?', true),
            $field('choices', 'Which of these have you noticed lately?', false, ['Trouble sleeping', 'Low mood', 'Worry or anxiety', 'Stress at work', 'Relationship strain', 'Chronic pain'], 'Tick any that fit.'),
            $field('long', 'Medications you take now (and for what)'),
            $field('short', 'Emergency contact: name and relationship', true),
            $field('short', 'Emergency contact: phone number', true),
        ], false);
        $save->handle(new FormTemplate, ['name' => 'Informed consent for therapy', 'is_for_new_patients' => true, 'is_active' => false], [
            $field('text', "Therapy is a collaborative process. Sessions are 50 minutes, online, and private-pay.\n\nWhat you share is confidential, with the limits the law sets: if you or someone else is at risk of serious harm, if a child or vulnerable adult is being harmed, or if a court orders records.\n\nYou can ask questions about the process at any time, and you may end therapy whenever you choose."),
            $field('text', 'Cancellations: please give at least 24 hours notice. A session cancelled later, or missed, is charged in full.'),
        ], true);
        $save->handle(new FormTemplate, ['name' => 'Telehealth consent', 'is_for_new_patients' => true, 'is_active' => false], [
            $field('text', "Sessions take place by secure video. Join from a private place where you won't be overheard, and on a connection you trust.\n\nIf the video drops, your therapist will call the number on your file. In an emergency, call 911 or 988."),
            $field('short', 'Where will you usually be during sessions? (city and state)', true, [], 'Your therapist must be licensed where you are.'),
        ], true);
    }
}
