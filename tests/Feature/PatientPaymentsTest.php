<?php

namespace Tests\Feature;

use App\Actions\Payments\WatchPayments;
use App\Enums\PatientPaymentStatus;
use App\Enums\StripePermission;
use App\Models\Appointment;
use App\Models\Organization;
use App\Models\OrganizationPaymentAccount;
use App\Models\Patient;
use App\Models\PatientPayment;
use App\Models\PaymentCustomer;
use App\Notifications\ConnectionNeedsAttention;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Clients pay on the card they already saved in the clinic's own Stripe account: nothing to enter again. */
class PatientPaymentsTest extends TestCase
{
    use RefreshDatabase;

    /** A made-up key in Stripe's shape (split so it never reads as a real one). */
    private const KEY = 'rk_'.'live_'.'0123456789abcdefABCDEF';

    private const API = 'https://api.stripe.com/v1';

    /** What Stripe answers a restricted key for something it may not do (403). */
    private const REFUSED = ['error' => ['message' => 'The provided key does not have the required permissions for this endpoint.']];

    private Organization $clinic;

    private Patient $jordan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2027-03-04 18:00', 'UTC'));
        $this->clinic = Organization::factory()->create(['name' => 'Calm Mind']);
        $this->signInToClinic($this->clinic);
        $this->jordan = Patient::factory()->for($this->clinic)->create(['first_name' => 'Jordan', 'last_name' => 'Lee']);
        $this->jordan->emails()->create(['organization_id' => $this->clinic->id, 'email' => 'jordan@example.com', 'is_primary' => true]);
    }

    /** @param  list<array<string, mixed>>  $customers  as Stripe lists them */
    private function stripe(array $customers = [], array $overrides = []): void
    {
        Http::fake(array_replace([
            self::API.'/account' => Http::response(['id' => 'acct_123', 'settings' => ['dashboard' => ['display_name' => 'Calm Mind Therapy']]]),
            self::API.'/customers?limit=1' => Http::response(['data' => []]),
            self::API.'/customers?*' => Http::response(['data' => $customers, 'has_more' => false]),
            self::API.'/payment_methods?*' => Http::response(['data' => []]),
            self::API.'/charges?*' => Http::response(['data' => [], 'has_more' => false]),
            self::API.'/payment_intents?*' => Http::response(['data' => []]),   // the permission check's read
            self::API.'/payment_intents' => Http::response(['id' => 'pi_1', 'status' => 'succeeded']),
        ], $overrides));
    }

    private function customer(string $id, ?string $email, ?string $phone = null, ?array $card = ['id' => 'pm_1', 'brand' => 'visa', 'last4' => '4242', 'exp_month' => 8, 'exp_year' => 2029]): array
    {
        return ['id' => $id, 'name' => 'Someone', 'email' => $email, 'phone' => $phone, 'invoice_settings' => ['default_payment_method' => $card ? ['id' => $card['id'], 'card' => $card] : null], 'default_source' => null];
    }

    private function connected(): void
    {
        OrganizationPaymentAccount::create(['organization_id' => $this->clinic->id, 'secret_key' => self::KEY, 'is_live' => true]);
        PaymentCustomer::create(['organization_id' => $this->clinic->id, 'external_customer_id' => 'cus_jordan', 'patient_id' => $this->jordan->id, 'external_payment_method_id' => 'pm_1', 'card_brand' => 'visa', 'card_last4' => '4242', 'card_exp_month' => 8, 'card_exp_year' => 2029, 'synced_at' => now()]);
    }

    public function test_a_clinic_connects_its_stripe_and_its_customers_link_to_their_clients_by_email_or_phone(): void
    {
        $sam = Patient::factory()->for($this->clinic)->create(['first_name' => 'Sam']);
        $sam->phones()->sole()->update(['number' => '+18015550142']);
        $this->stripe([
            $this->customer('cus_jordan', 'Jordan@Example.com'),
            $this->customer('cus_sam', null, '(801) 555-0142'),
            $this->customer('cus_stranger', 'nobody@example.com', null, null),
        ], [self::API.'/customers?limit=1' => Http::sequence()->push(['error' => ['message' => 'Invalid API Key provided']], 401)->push(['data' => []])]);

        $this->post('/settings/payments/connect', ['secret_key' => self::KEY])->assertSessionHasErrors(['secret_key' => "Stripe didn't accept this key. Copy it again from Stripe → Developers → API keys."]);
        $this->post('/settings/payments/connect', ['secret_key' => self::KEY])->assertSessionHas('success');

        $this->assertSame(['Calm Mind Therapy', true], [OrganizationPaymentAccount::sole()->account_name, OrganizationPaymentAccount::sole()->is_live]);
        $this->assertSame($this->jordan->id, PaymentCustomer::where('external_customer_id', 'cus_jordan')->sole()->patient_id);
        $this->assertSame($sam->id, PaymentCustomer::where('external_customer_id', 'cus_sam')->sole()->patient_id);
        $this->get('/settings/payments')->assertInertia(fn (Assert $page) => $page->where('counts.matched', 2)->where('counts.with_card', 2)->where('counts.unmatched', 1)
            ->where('unmatched.0.email', 'nobody@example.com')->missing('account.secret_key'));
    }

    public function test_someone_matches_the_rest_by_hand_or_sets_them_aside(): void
    {
        $this->connected();
        $stranger = PaymentCustomer::create(['organization_id' => $this->clinic->id, 'external_customer_id' => 'cus_x', 'synced_at' => now()]);
        $other = PaymentCustomer::create(['organization_id' => $this->clinic->id, 'external_customer_id' => 'cus_y', 'synced_at' => now()]);

        $this->patch("/settings/payments/customers/{$stranger->id}", ['patient' => $this->jordan->ulid])->assertSessionHas('success', 'Linked to Jordan Lee.');
        $this->patch("/settings/payments/customers/{$other->id}", ['ignore' => true])->assertSessionHas('success');

        $this->assertSame($this->jordan->id, $stranger->fresh()->patient_id);
        $this->assertTrue($other->fresh()->is_ignored);
        $this->assertSame(0, PaymentCustomer::unmatched()->count());
    }

    public function test_a_saved_card_is_charged_once_for_a_session_with_nothing_clinical_sent_to_stripe(): void
    {
        $this->connected();
        $this->stripe();
        $session = Appointment::factory()->for($this->clinic)->create(['patient_id' => $this->jordan->id, 'starts_at' => CarbonImmutable::parse('2027-03-03 17:00', 'UTC')]);

        $this->get("/patients/{$this->jordan->ulid}")->assertInertia(fn (Assert $page) => $page->where('payments.card', 'Visa ···· 4242, expires 08/29')->where('payments.can_charge', true)
            ->where('payments.sessions.0.ulid', $session->ulid));

        $this->post("/patients/{$this->jordan->ulid}/payments", ['amount' => '150', 'session' => $session->ulid])->assertSessionHas('success', 'Charged $150.00 to Visa ···· 4242, expires 08/29.');

        $payment = PatientPayment::sole();
        $this->assertSame([PatientPaymentStatus::Succeeded, 15000, $session->id, 'pi_1'], [$payment->status, $payment->amount_cents, $payment->appointment_id, $payment->external_payment_id]);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/payment_intents') && $request->header('Idempotency-Key')[0] === "vistora-{$payment->ulid}"
            && $request['off_session'] === 'true' && $request['customer'] === 'cus_jordan' && str_starts_with($request['description'], 'Session ') && $request['metadata'] === ['vistora_payment' => $payment->ulid]);
    }

    public function test_a_decline_or_a_bank_that_wants_the_client_is_kept_and_said_plainly(): void
    {
        $this->connected();
        $this->stripe([], [self::API.'/payment_intents' => Http::sequence()
            ->push(['error' => ['code' => 'card_declined', 'decline_code' => 'insufficient_funds', 'message' => 'Your card has insufficient funds.', 'payment_intent' => ['id' => 'pi_2']]], 402)
            ->push(['error' => ['code' => 'authentication_required', 'message' => 'This payment requires authentication.']], 402)]);

        $this->post("/patients/{$this->jordan->ulid}/payments", ['amount' => '150'])->assertSessionHas('warning', "\$150.00 didn't go through. Declined: not enough funds on the card.");
        $this->post("/patients/{$this->jordan->ulid}/payments", ['amount' => '150'])->assertSessionHas('warning');

        $this->assertSame([PatientPaymentStatus::Failed, PatientPaymentStatus::NeedsClient], PatientPayment::orderBy('id')->pluck('status')->all());
    }

    /** @return array<string, mixed> a charge as Stripe lists it */
    private function charge(string $id, int $amount, string $created, array $overrides = []): array
    {
        return [
            'id' => $id, 'amount' => $amount, 'amount_refunded' => 0, 'status' => 'succeeded', 'disputed' => false, 'payment_intent' => null,
            'created' => CarbonImmutable::parse($created, 'UTC')->getTimestamp(), 'description' => null, 'failure_message' => null, 'receipt_url' => "https://pay.stripe.com/receipts/{$id}",
            'payment_method_details' => ['card' => ['brand' => 'visa', 'last4' => '4242']],
            ...$overrides,
        ];
    }

    public function test_the_chart_shows_everything_the_client_paid_in_stripe_however_it_was_made(): void
    {
        $this->connected();
        $session = Appointment::factory()->for($this->clinic)->create(['patient_id' => $this->jordan->id, 'starts_at' => CarbonImmutable::parse('2027-03-03 17:00', 'UTC')]);
        PatientPayment::create(['organization_id' => $this->clinic->id, 'patient_id' => $this->jordan->id, 'appointment_id' => $session->id, 'payment_customer_id' => PaymentCustomer::sole()->id,
            'amount_cents' => 15000, 'status' => PatientPaymentStatus::Succeeded, 'external_payment_id' => 'pi_vistora', 'card_brand' => 'visa', 'card_last4' => '4242']);
        $this->stripe([], [self::API.'/charges?*' => Http::response(['has_more' => false, 'data' => [
            $this->charge('ch_3', 15000, '2027-03-03 18:00', ['payment_intent' => 'pi_vistora']),
            $this->charge('ch_2', 9000, '2027-02-10 18:00', ['status' => 'failed', 'failure_message' => 'Your card was declined.']),
            $this->charge('ch_1', 20000, '2026-11-20 18:00', ['amount_refunded' => 5000, 'description' => 'Invoice 0042']),
        ]])]);

        $this->get("/patients/{$this->jordan->ulid}")->assertInertia(fn (Assert $page) => $page
            ->missing('stripeHistory')   // read from Stripe after the chart shows
            ->loadDeferredProps(fn (Assert $reload) => $reload
                ->where('stripeHistory.error', null)
                ->where('stripeHistory.summary.paid_cents', 30000)   // $150 + $200, less $50 refunded; the decline paid nothing
                ->where('stripeHistory.summary.refunded_cents', 5000)
                ->where('stripeHistory.summary.payments', 2)
                ->where('stripeHistory.summary.since', 'Nov 20, 2026')
                ->has('stripeHistory.payments', 3)
                ->where('stripeHistory.payments.0.by', 'Charged in Vistora by '.auth()->user()->name)
                ->where('stripeHistory.payments.0.what', 'For the Mar 3 visit')
                ->where('stripeHistory.payments.1.state.value', 'failed')
                ->where('stripeHistory.payments.1.failure', 'Your card was declined.')
                ->where('stripeHistory.payments.2.by', 'In Stripe')
                ->where('stripeHistory.payments.2.what', 'Invoice 0042')
                ->where('stripeHistory.payments.2.state.value', 'partly_refunded')));

        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/charges?') && $request['customer'] === 'cus_jordan');
    }

    public function test_a_key_without_charges_read_is_kept_and_the_chart_shows_only_what_was_charged_in_vistora(): void
    {
        Notification::fake();
        $this->connected();
        $this->stripe([], [self::API.'/charges?*' => Http::response(self::REFUSED, 403)]);

        $chart = fn () => $this->get("/patients/{$this->jordan->ulid}")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('payments.card', 'Visa ···· 4242, expires 08/29')
            ->loadDeferredProps(fn (Assert $reload) => $reload
                ->where('stripeHistory.needs_permission', true)
                ->where('stripeHistory.can_fix', true)
                ->where('stripeHistory.summary', null)   // no partial numbers
                ->where('stripeHistory.error', null)));
        $chart();
        $chart();

        $this->assertTrue(OrganizationPaymentAccount::sole()->lacks(StripePermission::Charges));
        $this->assertCount(1, Http::recorded(fn (Request $request) => str_contains($request->url(), '/charges?')));   // once refused, Stripe isn't asked again
        Notification::assertSentToTimes(auth()->user(), ConnectionNeedsAttention::class, 1);
    }

    public function test_a_key_missing_a_permission_is_not_connected_and_says_what_to_give_it(): void
    {
        $this->stripe([], [
            self::API.'/customers?limit=1' => Http::response(['data' => [['id' => 'cus_jordan']]]),
            self::API.'/charges?*' => Http::response(self::REFUSED, 403),
            self::API.'/payment_methods?*' => Http::response(self::REFUSED, 403),
        ]);

        $this->post('/settings/payments/connect', ['secret_key' => self::KEY])->assertSessionHasErrors(['secret_key' => 'The Vistora key in Stripe is missing PaymentMethods: Read and Charges: Read.'
            .' In Stripe, edit the key and give it PaymentMethods: Read and Charges: Read, then paste it again.']);
        $this->assertSame(0, OrganizationPaymentAccount::count());
    }

    public function test_the_daily_check_notes_a_permission_taken_away_tells_the_admins_once_and_the_settings_show_it(): void
    {
        Notification::fake();
        $this->connected();
        $this->stripe([], [self::API.'/payment_intents?*' => Http::response(self::REFUSED, 403)]);

        $this->assertSame(1, app(WatchPayments::class)->handle());
        $this->assertSame(1, app(WatchPayments::class)->handle());

        $this->assertSame([StripePermission::PaymentIntents], OrganizationPaymentAccount::sole()->missing_permissions->all());
        Notification::assertSentToTimes(auth()->user(), ConnectionNeedsAttention::class, 1);
        $this->get('/settings')->assertInertia(fn (Assert $page) => $page->where('summaries.payments', ['text' => 'Stripe key missing PaymentIntents: Write', 'attention' => true]));
        $this->get('/settings/payments')->assertInertia(fn (Assert $page) => $page
            ->where('account.permissions.3.label', 'PaymentIntents: Write')->where('account.permissions.3.has', false)
            ->where('account.permissions.2.has', true));
    }

    public function test_check_again_clears_what_was_given_and_stripe_out_of_reach_decides_nothing(): void
    {
        $this->connected();
        OrganizationPaymentAccount::sole()->update(['missing_permissions' => [StripePermission::Charges]]);
        $this->stripe([], [self::API.'/customers?limit=1' => Http::sequence()->pushFailedConnection()->push(['data' => []])]);

        $this->post('/settings/payments/check')->assertSessionHas('warning', "Couldn't reach Stripe. Try again in a minute.");
        $this->assertTrue(OrganizationPaymentAccount::sole()->lacks(StripePermission::Charges));

        $this->post('/settings/payments/check')->assertSessionHas('success', 'The key has every permission Vistora needs.');
        $this->assertTrue(OrganizationPaymentAccount::sole()->missing_permissions->isEmpty());
    }

    public function test_only_staff_who_may_charge_can_and_a_session_must_be_the_clients_own(): void
    {
        $this->connected();
        $this->stripe();
        $someoneElses = Appointment::factory()->for($this->clinic)->create();

        $this->post("/patients/{$this->jordan->ulid}/payments", ['amount' => '150', 'session' => $someoneElses->ulid])->assertNotFound();

        $this->signInToClinic($this->clinic, 'front_desk');
        $this->post("/patients/{$this->jordan->ulid}/payments", ['amount' => '150'])->assertForbidden();
        $this->get("/patients/{$this->jordan->ulid}")->assertInertia(fn (Assert $page) => $page->where('payments', null));   // no billing.view
        $this->assertSame(0, PatientPayment::count());
    }
}
