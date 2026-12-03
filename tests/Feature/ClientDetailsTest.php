<?php

namespace Tests\Feature;

use App\Actions\Messages\ChangeTextConsent;
use App\Actions\Settings\InstallDefaultConstants;
use App\Enums\AuditAction;
use App\Enums\ConsentSource;
use App\Enums\ConsentType;
use App\Models\AuditLog;
use App\Models\ConstantDetail;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\Provider;
use App\Support\Patients\ClientForm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Staff add a client, or change one's details: who they are, their numbers and what each agreed to, their address and emergency contact. */
class ClientDetailsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $clinic;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clinic = Organization::factory()->create(['name' => 'Calm Mind']);
        $this->signInToClinic($this->clinic);
        (new InstallDefaultConstants)->handle($this->clinic);
    }

    /** @return array<string, mixed> */
    private function details(array $overrides = []): array
    {
        return array_replace_recursive([
            'first_name' => 'Jordan', 'last_name' => 'Reyes', 'preferred_name' => 'Jo', 'pronouns' => 'they/them',
            'date_of_birth' => '1990-05-04', 'sex_at_birth' => 'female', 'gender_identity' => 'non_binary', 'preferred_language' => 'es', 'provider' => '',
            'phones' => [['number' => '(801) 555-0142', 'type' => 'mobile', 'texts' => true]], 'main' => 0,
            'address' => ['line1' => '12 Elm St', 'line2' => '', 'city' => 'Provo', 'state' => 'UT', 'postal_code' => '84601'],
            'emergency' => ['name' => 'Sam Reyes', 'relationship' => 'spouse', 'phone' => '801-555-0199'],
        ], $overrides);
    }

    public function test_a_new_client_is_kept_with_what_they_agreed_to_and_opens_on_their_chart(): void
    {
        $provider = Provider::factory()->for($this->clinic)->create();

        $response = $this->post('/patients', $this->details(['provider' => $provider->ulid, 'email' => 'Jo@Example.com', 'email_agreed' => true]));

        $client = Patient::sole();
        $response->assertRedirect("/patients/{$client->ulid}");
        $this->assertSame(['Jo', 'they/them', 'es', $provider->id], [$client->preferred_name, $client->pronouns, $client->preferred_language, $client->primary_provider_id]);
        $this->assertNotNull($client->mrn);
        $phone = $client->phones()->sole();
        $this->assertSame(['+18015550142', true, true], [$phone->number, $phone->is_primary, $phone->can_receive_sms]);
        $texts = $client->consents()->where('consent_type', ConsentType::Sms)->sole();
        $this->assertSame([true, ConsentSource::Staff, ChangeTextConsent::STAFF_DISCLOSURE_VERSION], [$texts->is_granted, $texts->source, $texts->disclosure_version]);
        $this->assertSame('jo@example.com', $client->emailableAddress()->email);

        $this->get("/patients/{$client->ulid}")->assertInertia(fn (Assert $page) => $page
            ->where('patient.preferred_name', 'Jo')
            ->where('patient.pronouns', 'they/them')
            ->where('patient.language', 'Spanish')
            ->where('patient.address', '12 Elm St, Provo, UT 84601')
            ->where('patient.emergency', ['name' => 'Sam Reyes', 'relationship' => 'Spouse', 'phone' => '(801) 555-0199']));
    }

    public function test_create_and_book_goes_on_to_their_first_session_with_them_picked(): void
    {
        $this->post('/patients', $this->details(['then' => 'book']))
            ->assertRedirect(route('appointments.calendar', ['view' => 'week', 'book' => Patient::sole()->ulid]));
    }

    public function test_a_therapist_adding_a_client_has_themselves_as_the_provider_to_start(): void
    {
        $mine = Provider::factory()->for($this->clinic)->create(['user_id' => auth()->id()]);
        Provider::factory()->for($this->clinic)->create();

        $this->get('/patients')->assertInertia(fn (Assert $page) => $page->reloadOnly('clientForm', fn (Assert $reload) => $reload
            ->where('clientForm.me', $mine->ulid)
            ->where('clientForm.canBook', true)));
    }

    public function test_someone_who_may_already_have_a_chart_is_shown_it_before_another_is_made(): void
    {
        $existing = Patient::factory()->for($this->clinic)->create(['first_name' => 'Jordan', 'last_name' => 'Reyes', 'date_of_birth' => '1990-05-04']);

        $this->postJson('/patients/matches', ['last_name' => 'reyes', 'date_of_birth' => '1990-05-04', 'phones' => ['']])
            ->assertOk()->assertJsonPath('0.ulid', $existing->ulid);
        $this->post('/patients', $this->details())->assertSessionHasErrors(['confirm_new' => 'They may already have a chart: Jordan Reyes, born 05/04/1990.']);
        $this->assertSame(1, Patient::count());

        $this->post('/patients', $this->details(['confirm_new' => true]))->assertSessionHasNoErrors();   // staff looked: someone else
        $this->assertSame(2, Patient::count());
    }

    public function test_changing_details_keeps_each_number_with_what_it_agreed_to(): void
    {
        $this->post('/patients', $this->details(['phones' => [['number' => '801-555-0142', 'type' => 'mobile', 'texts' => true], ['number' => '801-555-0150', 'type' => 'home', 'texts' => false]]]));
        $client = Patient::sole();

        $this->put("/patients/{$client->ulid}", $this->details([
            'version' => ClientForm::fingerprint($client),
            'first_name' => 'Jordana',
            'phones' => [['number' => '801-555-0177', 'type' => 'mobile', 'texts' => false], ['number' => '801-555-0142', 'type' => 'mobile', 'texts' => true]],
            'main' => 1,
            'address' => ['line1' => '', 'city' => '', 'state' => '', 'postal_code' => ''],
            'emergency' => ['name' => '', 'relationship' => '', 'phone' => ''],
        ]))->assertSessionHasNoErrors()->assertRedirect("/patients/{$client->ulid}");

        $phones = $client->phones()->get()->keyBy('number');
        $this->assertSame(['+18015550142', '+18015550177'], $phones->keys()->sort()->values()->all());   // the home number is gone
        $this->assertTrue($phones['+18015550142']->can_receive_sms && $phones['+18015550142']->is_primary);   // kept, and now the main one
        $this->assertFalse($phones['+18015550177']->can_receive_sms);   // a new number agreed to nothing
        $this->assertSame(1, $client->consents()->where('consent_type', ConsentType::Sms)->count());   // no new consent: nothing changed for the number that agreed
        $this->assertSame('Jordana', $client->fresh()->first_name);
        $this->assertSame(0, $client->addresses()->count() + $client->contacts()->count());   // cleared
    }

    public function test_a_number_that_texted_stop_isnt_turned_back_on_by_staff(): void
    {
        $this->post('/patients', $this->details(['phones' => [['number' => '801-555-0142', 'type' => 'mobile', 'texts' => false]]]));
        $client = Patient::sole();
        $client->consents()->create(['consent_type' => ConsentType::Sms, 'purpose' => 'appointment', 'is_granted' => false, 'source' => ConsentSource::SmsReply, 'decided_at' => now()]);

        $this->put("/patients/{$client->ulid}", $this->details(['version' => ClientForm::fingerprint($client), 'phones' => [['number' => '801-555-0142', 'type' => 'mobile', 'texts' => true]]]))
            ->assertSessionHasErrors('phones.0.texts');
        $this->assertFalse($client->phones()->sole()->can_receive_sms);
    }

    public function test_the_details_form_opens_with_what_the_chart_holds(): void
    {
        $this->post('/patients', $this->details());
        $client = Patient::sole();

        $this->get("/patients/{$client->ulid}")->assertInertia(fn (Assert $page) => $page->missing('clientForm'));   // not until it opens
        $this->get("/patients/{$client->ulid}")->assertInertia(fn (Assert $page) => $page->reloadOnly('clientForm', fn (Assert $reload) => $reload
            ->where('clientForm.values.phones.0', ['number' => '(801) 555-0142', 'type' => 'mobile', 'texts' => true])
            ->where('clientForm.values.emergency.relationship', 'spouse')
            ->where('clientForm.values.address.state', 'UT')
            ->has('clientForm.languages')));
    }

    public function test_a_save_over_someone_elses_changes_since_the_form_opened_is_refused(): void
    {
        $this->post('/patients', $this->details());
        $client = Patient::sole();
        $opened = ClientForm::fingerprint($client);
        $this->put("/patients/{$client->ulid}", $this->details(['version' => $opened, 'phones' => [['number' => '801-555-0142', 'type' => 'mobile', 'texts' => true], ['number' => '801-555-0150', 'type' => 'work', 'texts' => false]]]))
            ->assertSessionHasNoErrors();   // a colleague added a work number

        $this->put("/patients/{$client->ulid}", $this->details(['version' => $opened, 'first_name' => 'Jordana']))->assertSessionHasErrors('version');

        $this->assertSame(['Jordan', 2], [$client->fresh()->first_name, $client->phones()->count()]);   // theirs stays
    }

    public function test_a_choice_the_clinic_took_off_its_lists_stays_with_the_client_who_has_it(): void
    {
        $this->post('/patients', $this->details());
        $client = Patient::sole();
        ConstantDetail::of('languages')->where('code', 'es')->update(['is_active' => false]);

        $this->get("/patients/{$client->ulid}")->assertInertia(fn (Assert $page) => $page->reloadOnly('clientForm', fn (Assert $reload) => $reload
            ->where('clientForm.languages', fn ($languages) => collect($languages)->firstWhere('value', 'es')['label'] === 'Spanish (no longer listed)')));
        $this->put("/patients/{$client->ulid}", $this->details(['version' => ClientForm::fingerprint($client), 'pronouns' => 'she/her']))->assertSessionHasNoErrors();
        $this->post('/patients', $this->details(['first_name' => 'Ana', 'last_name' => 'Ruiz', 'confirm_new' => true]))->assertSessionHasErrors('preferred_language');   // not for anyone new
    }

    public function test_looking_for_charts_by_name_and_birth_date_is_audited(): void
    {
        $this->postJson('/patients/matches', ['last_name' => 'Reyes', 'date_of_birth' => '1990-05-04'])->assertOk();

        $this->assertTrue(AuditLog::where('action', AuditAction::Search)->exists());
    }
}
