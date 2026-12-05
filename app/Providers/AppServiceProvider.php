<?php

namespace App\Providers;

use App\Enums\PeopleTerm;
use App\Enums\Permission;
use App\Enums\PlatformAbility;
use App\Enums\VisitTerm;
use App\Models;
use App\Models\User;
use App\Services\Sms\SignedJsonWebhooks;
use App\Services\Sms\SmsWebhooks;
use App\Services\Sms\TwilioWebhooks;
use App\Support\Database\CorePkg;
use App\Support\Tenancy\TenantBlueprint;
use App\Support\Tenancy\TenantContext;
use App\Support\WaitingWork;
use App\View\Composers\ShellComposer;
use Illuminate\Auth\Events\Authenticated;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(TenantContext::class);

        // Posts in our own signed JSON (/api/sms/*): a relay, or tests. Twilio posts to its own routes (TwilioWebhooks).
        $this->app->bind(SmsWebhooks::class, fn () => new SignedJsonWebhooks(config('services.sms.webhook_secret')));
        $this->app->bind('sms-webhooks.twilio', TwilioWebhooks::class);   // a provider's own posts, by name: /api/sms/{name}/* (middleware 'sms-webhook:…,{name}')
    }

    /** Requests a minute for one Pulse token (one clinic); each clinic has its own allowance. */
    public const PULSE_REQUESTS_PER_MINUTE = 240;

    /**
     * Requests per minute for each throttled purpose (routes use throttle:{name}). Each purpose keeps
     * its own count, per signed-in user or else per IP: browsing open times must never use up the
     * allowance for booking one (a bare throttle:5,1 shares one count across every route of an IP).
     */
    /** Codes one address may ask the booking page for, a minute and a day (a family booking for several people stays under it). */
    public const BOOKING_CODES_PER_ADDRESS_PER_MINUTE = 5;

    public const BOOKING_CODES_PER_ADDRESS_PER_DAY = 15;

    public const RATE_LIMITS = [
        'booking-slots' => 30,
        'booking-book' => 5,
        'booking-code-check' => 10,
        'visit-link' => 30,
        'times-link' => 30,
        'forms-link' => 60,
        'calendar-import' => 10,   // each reads a calendar from outside, or books hundreds of sessions   // a form saved on the way, page by page
        'password-email' => 6,
        'password-reset' => 6,
        'two-factor' => 6,
        'recovery-codes' => 6,
        'pulse-connections' => 10,
        'crisis-alert-test' => 10,
        'texting-test' => 10,
        'payments-check' => 10,   // each check is four calls to the clinic's Stripe
        'email-test' => 10,
        'mailbox-connect' => 10,   // each signs in to the clinic's mail server: never so often it locks the mailbox
        'note-drafts' => 10,   // a model call each
        'sms-webhook' => 600,   // a provider posts from a few addresses, for every clinic
        'portal-invite' => 30,   // an invitation opened and accepted
        'portal-code' => 5,   // codes emailed (each is an email; SendPortalCode also limits per account)
        'portal-code-check' => 10,   // codes typed (CheckPortalCode also limits each code's tries)
        'portal' => 120,   // a signed-in client's pages and saves
    ];

    /** Commands besides migrate* that build or fill the schema, so they run as its owner. */
    private const SCHEMA_COMMANDS = ['db:seed', 'db:wipe', 'schema:dump'];

    public function boot(): void
    {
        Blueprint::mixin(new TenantBlueprint);
        // A people address made outside a clinic page (a job, the console): the clinic's page redirects it
        // to its own word (UseClinicPeopleWord sets the clinic's word on its pages).
        URL::defaults(['people' => PeopleTerm::Patient->path()]);

        // The database knows who is acting (core_pkg.current_user_id) and stamps authors from it.
        // Only staff are users: a client in the portal (guard portal) acts as nobody, and the audit trail names their account.
        Event::listen(Authenticated::class, fn (Authenticated $event) => $event->user instanceof User ? CorePkg::actAs((int) $event->user->getAuthIdentifier()) : null);
        Event::listen(Logout::class, fn (Logout $event) => $event->user instanceof User ? CorePkg::actAs(null) : null);

        // The app works as its runtime login (RLS applies); building the schema and seeding it is the owner's
        // job, so those commands switch to the migrator connection (config/database.php).
        Event::listen(CommandStarting::class, function (CommandStarting $event): void {
            if (str_starts_with((string) $event->command, 'migrate') || in_array($event->command, self::SCHEMA_COMMANDS, true)) {
                DB::setDefaultConnection('migrator');
            }
        });

        // behind the host's proxy: the client's own address and scheme; on a real server every link is https
        if (filled(config('app.trusted_proxies'))) {
            TrustProxies::at(config('app.trusted_proxies') === '*' ? '*' : array_map('trim', explode(',', config('app.trusted_proxies'))));
        }
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        // Keyed by the token itself (its hash), not by IP: every clinic's Pulse calls come from the
        // same servers, and one busy clinic must not use up another's allowance.
        RateLimiter::for('pulse', fn (Request $request) => Limit::perMinute(self::PULSE_REQUESTS_PER_MINUTE)
            ->by('pulse:'.hash('sha256', (string) ($request->bearerToken() ?? $request->ip()))));
        foreach (self::RATE_LIMITS as $purpose => $perMinute) {
            RateLimiter::for($purpose, fn (Request $request) => Limit::perMinute($perMinute)->by("{$purpose}:".($request->user()?->getAuthIdentifier() ?? $request->ip())));
        }
        // texted codes cost the clinic: an address also gets only a few a day (SendBookingCode limits each clinic too)
        RateLimiter::for('booking-code', fn (Request $request) => [
            Limit::perMinute(self::BOOKING_CODES_PER_ADDRESS_PER_MINUTE)->by('booking-code:'.$request->ip()),
            Limit::perDay(self::BOOKING_CODES_PER_ADDRESS_PER_DAY)->by('booking-code-day:'.$request->ip()),
        ]);

        // One password policy (Password::defaults()): long, mixed case, a number, and not in a known
        // data breach. The breach check sends only the first 5 characters of the password's SHA-1
        // hash to haveibeenpwned.com (k-anonymity), never the password; if that service can't be
        // reached the check passes rather than block a staff member.
        Password::defaults(fn () => Password::min(12)->mixedCase()->numbers()->uncompromised());

        // Header and sidebar share one picture of the signed-in user and their workspace.
        $this->app->scoped(ShellComposer::class);
        View::composer(['components.layouts.app.header', 'components.layouts.app.sidebar'], ShellComposer::class);
        // How the clinic's screens speak and what they show (clinic_words(), patient_id_line()), read once per request.
        $this->app->scoped('clinic.display', function () {
            $settings = tenant_id() !== null ? Models\OrganizationSettings::current() : null;

            return [
                // the clinic's words for :person / :people and :visit / :visits
                'words' => [...($settings->people_term ?? PeopleTerm::Patient)->words(), ...($settings->visit_term ?? VisitTerm::Visit)->words()],
                'showMrn' => $settings->show_mrn ?? true,
                // one provider sees everyone: "with whom" and provider columns say nothing, so screens leave them out
                'oneProvider' => $settings !== null && Models\Provider::where('is_active', true)->count() === 1,
            ];
        });
        // What waits for the signed-in person, counted once per request (sidebar badges, dashboard).
        $this->app->scoped(WaitingWork::class, fn () => new WaitingWork(auth()->user()));

        // Clinic permissions ('patients.view', …) come from the user's roles in the current clinic.
        Gate::before(fn (User $user, string $ability) => Permission::tryFrom($ability) ? $user->hasPermission(Permission::from($ability)) : null);
        foreach (PlatformAbility::cases() as $ability) {   // platform staff, by their role (PlatformRole::allows)
            Gate::define($ability->value, fn (User $user) => $user->platformRole()?->allows($ability) ?? false);
        }

        // Outside production: fail on lazy loading (N+1), on unknown attributes and on silently dropped ones.
        Model::shouldBeStrict(! $this->app->isProduction());

        // Polymorphic columns (tasks.subject_type, audit_logs.subject_type, …) store these short names, not class names.
        Relation::enforceMorphMap([
            'agent_conversation' => Models\AgentConversation::class,
            'agent_conversation_review' => Models\AgentConversationReview::class,
            'agent_escalation_rule' => Models\AgentEscalationRule::class,
            'agent_handoff' => Models\AgentHandoff::class,
            'agent_message' => Models\AgentMessage::class,
            'agent_tool_call' => Models\AgentToolCall::class,
            'ai_prompt' => Models\AiPrompt::class,
            'api_client' => Models\ApiClient::class,
            'api_idempotency_key' => Models\ApiIdempotencyKey::class,
            'appointment' => Models\Appointment::class,
            'appointment_attendee' => Models\AppointmentAttendee::class,
            'appointment_procedure' => Models\AppointmentProcedure::class,
            'appointment_reminder' => Models\AppointmentReminder::class,
            'appointment_reminder_recipient' => Models\AppointmentReminderRecipient::class,
            'appointment_rule_override' => Models\AppointmentRuleOverride::class,
            'appointment_series' => Models\AppointmentSeries::class,
            'appointment_stage_change' => Models\AppointmentStageChange::class,
            'appointment_type' => Models\AppointmentType::class,
            'appointment_type_provider' => Models\AppointmentTypeProvider::class,
            'patient_group' => Models\PatientGroup::class,
            'patient_group_member' => Models\PatientGroupMember::class,
            'audit_log' => Models\AuditLog::class,
            'organization_settings' => Models\OrganizationSettings::class,
            'organization_specialty' => Models\OrganizationSpecialty::class,
            'provider_specialty' => Models\ProviderSpecialty::class,
            'specialty' => Models\Specialty::class,
            'patient_payment' => Models\PatientPayment::class,
            'organization_messaging_account' => Models\OrganizationMessagingAccount::class,
            'organization_email_account' => Models\OrganizationEmailAccount::class,
            'organization_payment_account' => Models\OrganizationPaymentAccount::class,
            'organization_phone_number' => Models\OrganizationPhoneNumber::class,
            'constant' => Models\Constant::class,
            'constant_detail' => Models\ConstantDetail::class,
            'data_import' => Models\DataImport::class,
            'data_import_row' => Models\DataImportRow::class,
            'external_reference' => Models\ExternalReference::class,
            'follow_up_outreach_attempt' => Models\FollowUpOutreachAttempt::class,
            'follow_up_request' => Models\FollowUpRequest::class,
            'patient_form' => Models\PatientForm::class,
            'form_template' => Models\FormTemplate::class,
            'form_template_version' => Models\FormTemplateVersion::class,
            'identity_verification' => Models\IdentityVerification::class,
            'import_column_mapping' => Models\ImportColumnMapping::class,
            'import_value_mapping' => Models\ImportValueMapping::class,
            'insurance_policy' => Models\InsurancePolicy::class,
            'location' => Models\Location::class,
            'location_closure' => Models\LocationClosure::class,
            'location_hour' => Models\LocationHour::class,
            'location_provider' => Models\LocationProvider::class,
            'organization' => Models\Organization::class,
            'organization_user' => Models\OrganizationUser::class,
            'organization_user_role' => Models\OrganizationUserRole::class,
            'patient' => Models\Patient::class,
            'patient_duplicate_dismissal' => Models\PatientDuplicateDismissal::class,
            'patient_access_token' => Models\PatientAccessToken::class,
            'patient_access_grant' => Models\PatientAccessGrant::class,
            'patient_account' => Models\PatientAccount::class,
            'patient_account_code' => Models\PatientAccountCode::class,
            'patient_address' => Models\PatientAddress::class,
            'patient_consent' => Models\PatientConsent::class,
            'progress_note' => Models\ProgressNote::class,
            'patient_diagnosis' => Models\PatientDiagnosis::class,
            'appointment_diagnosis' => Models\AppointmentDiagnosis::class,
            'superbill' => Models\Superbill::class,
            'superbill_line' => Models\SuperbillLine::class,
            'superbill_diagnosis' => Models\SuperbillDiagnosis::class,
            'superbill_line_modifier' => Models\SuperbillLineModifier::class,
            'superbill_line_diagnosis' => Models\SuperbillLineDiagnosis::class,
            'diagnosis_code' => Models\DiagnosisCode::class,
            'measure' => Models\Measure::class,
            'measure_item' => Models\MeasureItem::class,
            'measure_choice' => Models\MeasureChoice::class,
            'measure_band' => Models\MeasureBand::class,
            'patient_measure_score' => Models\PatientMeasureScore::class,
            'progress_note_addendum' => Models\ProgressNoteAddendum::class,
            'patient_contact' => Models\PatientContact::class,
            'patient_document' => Models\PatientDocument::class,
            'patient_email' => Models\PatientEmail::class,
            'patient_identifier' => Models\PatientIdentifier::class,
            'patient_message' => Models\PatientMessage::class,
            'payment_customer' => Models\PaymentCustomer::class,
            'message_wording' => Models\MessageWording::class,
            'patient_phone' => Models\PatientPhone::class,
            'payer' => Models\Payer::class,
            'payer_provider' => Models\PayerProvider::class,
            'plan' => Models\Plan::class,
            'plan_feature' => Models\PlanFeature::class,
            'platform_message_wording' => Models\PlatformMessageWording::class,
            'platform_staff' => Models\PlatformStaff::class,
            'provider' => Models\Provider::class,
            'provider_license' => Models\ProviderLicense::class,
            'provider_absence' => Models\ProviderAbsence::class,
            'role' => Models\Role::class,
            'schedule_template' => Models\ScheduleTemplate::class,
            'schedule_template_block' => Models\ScheduleTemplateBlock::class,
            'scheduling_rule' => Models\SchedulingRule::class,
            'subscription' => Models\Subscription::class,
            'subscription_change' => Models\SubscriptionChange::class,
            'task' => Models\Task::class,
            'task_attempt' => Models\TaskAttempt::class,
            'slot_offer' => Models\SlotOffer::class,
            'task_comment' => Models\TaskComment::class,
            'verification_code' => Models\VerificationCode::class,
            'usage_record' => Models\UsageRecord::class,
            'user' => User::class,
            'user_work_queue' => Models\UserWorkQueue::class,
            'visit_reason' => Models\VisitReason::class,
            'visit_stage' => Models\VisitStage::class,
            'waitlist_entry' => Models\WaitlistEntry::class,
            'waitlist_offer' => Models\WaitlistOffer::class,
            'work_queue' => Models\WorkQueue::class,
        ]);
    }
}
