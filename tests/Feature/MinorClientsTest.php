<?php

namespace Tests\Feature;

use App\Actions\Settings\InstallDefaultConstants;
use App\Enums\MinorMessages;
use App\Models\Organization;
use App\Models\OrganizationSettings;
use App\Models\Patient;
use App\Support\BlindIndex;
use App\Support\Patients\ClientForm;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** A client under 18 has a guardian, who gets the clinic's messages as each clinic sets it for their age, or as their chart says. */
class MinorClientsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $clinic;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-03-01 16:00:00');
        $this->clinic = Organization::factory()->create(['name' => 'Calm Mind']);
        $this->signInToClinic($this->clinic);
        (new InstallDefaultConstants)->handle($this->clinic);
    }

    /** @return array<string, mixed> a 15-year-old, and their mother */
    private function teen(array $overrides = []): array
    {
        return array_replace_recursive([
            'first_name' => 'Maya', 'last_name' => 'Lopez', 'date_of_birth' => '2011-06-01', 'sex_at_birth' => 'female', 'preferred_language' => 'en', 'provider' => '',
            'phones' => [['number' => '801-555-0142', 'type' => 'mobile', 'texts' => false]], 'main' => 0, 'address' => [], 'emergency' => [],
            'guardians' => [['name' => 'Ana Lopez', 'relationship' => 'parent', 'phone' => '801-555-0160', 'email' => 'Ana@Example.com', 'texts' => true, 'emails' => false]],
            'minor_messages' => '',
        ], $overrides);
    }

    public function test_each_clinic_starts_with_the_guardian_for_a_child_and_both_for_a_teen_and_may_change_it(): void
    {
        $settings = OrganizationSettings::for($this->clinic->id);
        $this->assertSame([MinorMessages::Guardian, MinorMessages::Both, 12], [$settings->minor_messages_child, $settings->minor_messages_teen, $settings->teen_from_age]);
        $this->assertSame([MinorMessages::Guardian, MinorMessages::Both], [$settings->minorMessagesAt(9), $settings->minorMessagesAt(15)]);

        $this->get('/settings/texts')->assertInertia(fn (Assert $page) => $page->has('minorChoices', 3)->where('values.teen_from_age', 12));
        $values = $this->get('/settings/texts')->viewData('page')['props'];
        $this->patch('/settings/texts', [...$values['values'], 'minor_messages_teen' => 'client', 'teen_from_age' => 14, 'version' => $values['version']])->assertSessionHasNoErrors();

        $this->assertSame([MinorMessages::Client, MinorMessages::Guardian], [OrganizationSettings::for($this->clinic->id)->minorMessagesAt(15), OrganizationSettings::for($this->clinic->id)->minorMessagesAt(13)]);
    }

    public function test_a_client_under_18_has_a_guardian_who_takes_only_what_they_agreed_to(): void
    {
        $this->post('/patients', [...$this->teen(), 'guardians' => []])->assertSessionHasErrors(['guardians' => 'Add their guardian: a client under 18 has one.']);
        $this->post('/patients', $this->teen(['guardians' => [['emails' => true, 'email' => '']]]))->assertSessionHasErrors('guardians.0.email');

        $this->post('/patients', $this->teen())->assertSessionHasNoErrors();

        $maya = Patient::sole();
        $guardian = $maya->guardians()->sole();
        $this->assertSame(['Ana Lopez', '+18015550160', 'ana@example.com'], [$guardian->full_name, $guardian->phone, $guardian->email]);
        $this->assertTrue($guardian->takesTexts());
        $this->assertFalse($guardian->takesEmails());
        $this->assertSame(BlindIndex::phone('+18015550160'), $guardian->phone_hash);   // a reply from her number finds Maya
        $this->assertSame(MinorMessages::Both, $maya->minorMessages());   // 15: the clinic's way for a teen

        $this->get("/patients/{$maya->ulid}")->assertInertia(fn (Assert $page) => $page
            ->where('patient.minor.label', 'Under 18')
            ->where('patient.minor_messages', "Their guardian and them (the clinic's way)")
            ->where('patient.guardians.0.reached_by', 'texts'));
    }

    public function test_a_guardian_keeps_when_they_agreed_until_their_number_changes(): void
    {
        $this->post('/patients', $this->teen());
        $maya = Patient::sole();
        $agreed = $maya->guardians()->sole()->texts_agreed_at;

        $this->travel(2)->days();
        $this->put("/patients/{$maya->ulid}", $this->teen(['version' => ClientForm::fingerprint($maya), 'minor_messages' => 'client']))->assertSessionHasNoErrors();
        $this->assertTrue($maya->guardians()->sole()->texts_agreed_at->equalTo($agreed));   // nothing changed for her
        $this->assertSame(MinorMessages::Client, $maya->fresh()->minorMessages());   // the chart's own choice

        $this->put("/patients/{$maya->ulid}", $this->teen(['version' => ClientForm::fingerprint($maya), 'guardians' => [['phone' => '801-555-0177']]]))->assertSessionHasNoErrors();
        $this->assertTrue($maya->guardians()->sole()->texts_agreed_at->isToday());   // a new number agrees as of now

        $this->put("/patients/{$maya->ulid}", $this->teen(['version' => ClientForm::fingerprint($maya), 'guardians' => [['phone' => '801-555-0177', 'texts' => false]]]))->assertSessionHasNoErrors();
        $this->assertFalse($maya->guardians()->sole()->takesTexts());
    }

    public function test_an_adult_has_no_say_by_a_guardian(): void
    {
        $this->post('/patients', [...$this->teen(['date_of_birth' => '1990-01-01']), 'guardians' => []])->assertSessionHasNoErrors();

        $this->assertNull(Patient::sole()->minorMessages());
    }
}
