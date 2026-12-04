<?php

namespace Tests\Feature;

use App\Enums\IdentityCheck;
use App\Enums\UnansweredRequest;
use App\Models\ApiClient;
use App\Models\Location;
use App\Models\Organization;
use App\Models\OrganizationSettings;
use App\Services\SmsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/** Settings: a home, one page per subject, each saving only its own fields, with history. */
class OrganizationSettingsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $clinic;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clinic = Organization::factory()->create(['name' => 'Calm Mind', 'timezone' => 'America/Denver']);
        $this->signInToClinic($this->clinic);
    }

    /** The props a settings page was opened with. */
    private function open(string $page): array
    {
        return $this->get("/settings/{$page}")->assertOk()->inertiaProps();
    }

    private function save(string $page, array $values, ?string $version = null): TestResponse
    {
        return $this->patch("/settings/{$page}", [...$this->open($page)['values'], ...$values, 'version' => $version ?? $this->open($page)['version']]);
    }

    public function test_the_home_shows_what_is_left_to_set_up_and_how_each_page_is_set(): void
    {
        Location::factory()->for($this->clinic)->create(['address_line1' => '1 Main St', 'phone' => '+18015550100']);

        $this->get('/settings')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('settings/Home')
            ->where('checklist.0', ['label' => 'Add the legal name and NPI', 'done' => false, 'route' => route('settings.profile')])
            ->where('checklist.1.done', true)
            ->where('summaries.texts.text', 'Reminder 24 hours before each visit')
            ->where('summaries.crisis-alerts.attention', true)
            ->where('summaries.email', ['text' => 'Email not connected', 'attention' => false])
            ->where('settingsNav.0.pages.0.url', route('settings.profile'))
            ->where('settingsNav.3.key', 'pulse')   // the five places: Pulse's four pages live in one
            ->has('settingsNav.3.pages', 4)
            ->where('settingsNav.4.pages.0.url', route('settings.staff.index'))
            ->where('settingsNav.4.pages.1.url', null)   // Security: coming soon
            ->where('settingsNav.5.tools', true));

        $this->get('/inbox')->assertInertia(fn (Assert $page) => $page->where('settingsNav', null));   // the menu only travels with settings pages
    }

    public function test_a_page_saves_only_its_own_fields_and_keeps_their_history(): void
    {
        $this->save('booking', ['slot_step_minutes' => 60, 'late_cancel_hours' => 24, 'late_cancel_policy' => ' $75 fee '])->assertSessionHasNoErrors();
        $this->save('texts', ['reminder_hours' => 48])->assertSessionHasNoErrors();

        $settings = OrganizationSettings::for($this->clinic->id);
        $this->assertSame([60, 24, '$75 fee', 48], [$settings->slot_step_minutes, $settings->late_cancel_hours, $settings->late_cancel_policy, $settings->reminder_hours]);
        $this->assertSame(IdentityCheck::CodeWhenRisky, $settings->identity_check);   // untouched

        $this->get('/settings/booking')->assertInertia(fn (Assert $page) => $page
            ->missing('history')   // loaded only when someone opens it
            ->reloadOnly('history', fn (Assert $reload) => $reload
                ->has('history', 3)   // this page's three changes; the reminder belongs to another page
                ->where('history', fn ($history) => collect($history)->contains(fn ($change) => $change['field'] === 'slot_step_minutes' && $change['from'] === 15 && $change['to'] === 60
                    && $change['by'] === auth()->user()->name && $change['label'] === 'Booking times start every (min)'))));
    }

    public function test_a_clinic_chooses_how_long_requests_wait_and_what_happens_when_no_one_answers(): void
    {
        $this->save('booking', ['approval_window_hours' => 5])->assertSessionHasErrors('approval_window_hours');   // not one of the offered windows
        $this->save('booking', ['approval_window_hours' => 16, 'unanswered_request' => 'approve'])->assertSessionHasNoErrors();

        $settings = OrganizationSettings::for($this->clinic->id);
        $this->assertSame(16, $settings->approval_window_hours);
        $this->assertSame(UnansweredRequest::Approve, $settings->unanswered_request);
    }

    public function test_texting_hours_are_a_span_within_a_day(): void
    {
        $this->save('texts', ['texts_from' => '21:00', 'texts_until' => '08:00'])->assertSessionHasErrors('texts_until');
        $this->save('texts', ['texts_from' => '09:00', 'texts_until' => '20:00'])->assertSessionHasNoErrors();

        $settings = OrganizationSettings::for($this->clinic->id);
        $this->assertSame(['09:00:00', '20:00:00'], [$settings->texts_from, $settings->texts_until]);
    }

    public function test_two_admins_on_the_same_page_never_overwrite_each_other_but_other_pages_dont_conflict(): void
    {
        $seenByBoth = $this->open('booking')['version'];
        $this->save('texts', ['reminder_hours' => 12]);   // someone changes another page meanwhile: no conflict
        $this->save('booking', ['slot_step_minutes' => 30], $seenByBoth)->assertSessionHasNoErrors();

        $this->save('booking', ['slot_step_minutes' => 10], $seenByBoth)
            ->assertSessionHasErrors(['version' => auth()->user()->name.' changed this 0 seconds ago. Reload to see it, then make your change again.']);
        $this->assertSame(30, OrganizationSettings::for($this->clinic->id)->slot_step_minutes);
    }

    public function test_the_rules_of_each_setting_hold(): void
    {
        $this->save('booking', ['late_cancel_hours' => 24, 'late_cancel_policy' => ''])->assertSessionHasErrors('late_cancel_policy');
        $this->save('booking', ['slot_step_minutes' => 7])->assertSessionHasErrors('slot_step_minutes');
        $this->save('profile', ['npi' => '123'])->assertSessionHasErrors('npi');
        $this->save('profile', ['npi' => '1234-567-890', 'legal_name' => 'Calm Mind LLC'])->assertSessionHasNoErrors();
        $this->assertSame('1234567890', $this->clinic->refresh()->npi);
    }

    public function test_asking_callers_less_must_be_confirmed(): void
    {
        $this->save('caller-identity', ['identity_check' => 'name_and_dob'])->assertSessionHasErrors('confirm_weaker');
        $this->save('caller-identity', ['identity_check' => 'name_and_dob', 'confirm_weaker' => true])->assertSessionHasNoErrors();
        $this->save('caller-identity', ['identity_check' => 'code_always'])->assertSessionHasNoErrors();   // asking more needs no yes

        $this->assertSame(IdentityCheck::CodeAlways, OrganizationSettings::for($this->clinic->id)->identity_check);
    }

    public function test_a_crisis_number_is_saved_only_after_a_test_text_reached_it(): void
    {
        $sent = [];
        $this->mock(SmsService::class)->shouldReceive('send')->andReturnUsing(function (int $organizationId, string $to, string $body) use (&$sent) {
            $sent[] = compact('to', 'body');

            return 'sms-1';
        });

        $this->save('crisis-alerts', ['urgent_alert_phone' => '(801) 555-0199'])->assertSessionHasErrors('code');
        $this->post('/settings/crisis-alerts/test', ['urgent_alert_phone' => '(801) 555-0199'])->assertSessionHas('success');
        $this->assertSame('+18015550199', $sent[0]['to']);
        preg_match('/code is (\d{6})/', $sent[0]['body'], $code);

        $this->save('crisis-alerts', ['urgent_alert_phone' => '(801) 555-0199', 'code' => $code[1] === '000000' ? '111111' : '000000'])->assertSessionHasErrors('code');
        $this->save('crisis-alerts', ['urgent_alert_phone' => '(801) 555-0188', 'code' => $code[1]])->assertSessionHasErrors('code');   // the code was for another number
        $this->save('crisis-alerts', ['urgent_alert_phone' => '(801) 555-0199', 'code' => $code[1]])->assertSessionHasNoErrors();
        $this->assertSame('+18015550199', OrganizationSettings::for($this->clinic->id)->urgent_alert_phone);

        $this->save('crisis-alerts', ['urgent_alert_phone' => ''])->assertSessionHas('warning');   // removing needs no test
        $this->assertNull(OrganizationSettings::for($this->clinic->id)->urgent_alert_phone);
    }

    public function test_a_pulse_token_needs_your_two_step_code_is_shown_once_and_can_be_turned_off(): void
    {
        $this->post('/settings/pulse/connections', ['name' => 'Pulse', 'code' => '123456'])
            ->assertSessionHasErrors(['code' => 'Turn on two-step verification for your account first (Account → Security).']);

        $secret = (new Google2FA)->generateSecretKey(32);
        auth()->user()->forceFill(['mfa_secret' => $secret, 'mfa_enabled_at' => now()])->save();
        auth()->user()->refresh();   // as it would be loaded on the next request
        $this->post('/settings/pulse/connections', ['name' => 'Pulse', 'code' => '000000'])->assertSessionHasErrors('code');
        $this->post('/settings/pulse/connections', ['name' => 'Pulse', 'code' => (new Google2FA)->getCurrentOtp($secret)])->assertSessionHas('success');

        $token = $this->get('/settings/pulse')->inertiaProps('newToken');
        $this->assertStringStartsWith('vst_', $token);
        $this->assertNull($this->get('/settings/pulse')->inertiaProps('newToken'));   // shown once
        $this->assertNotSame($token, ApiClient::sole()->token_hash);   // only its hash is kept

        $this->flushHeaders();
        $this->withToken($token)->getJson('/api/v1/agent/tools')->assertOk();

        $this->flushHeaders();
        $this->patch('/settings/pulse/connections/'.ApiClient::sole()->ulid.'/deactivate')->assertSessionHas('warning');
        $this->withToken($token)->getJson('/api/v1/agent/tools')->assertUnauthorized();
    }

    public function test_only_people_who_manage_settings_get_in(): void
    {
        $this->signInToClinic($this->clinic, 'front_desk');

        $this->get('/settings')->assertForbidden();
        $this->patch('/settings/texts', ['reminder_hours' => 1, 'version' => str_repeat('a', 64)])->assertForbidden();
    }
}
