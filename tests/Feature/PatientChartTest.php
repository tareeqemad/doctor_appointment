<?php

namespace Tests\Feature;

use App\Actions\Messages\ChangeTextConsent;
use App\Actions\Patients\MergePatients;
use App\Enums\AuditAction;
use App\Enums\Channel;
use App\Enums\Direction;
use App\Enums\MessageAuthor;
use App\Enums\MessageStatus;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** One patient's chart: how to reach them, their visits and texts, and the charts merged into it. */
class PatientChartTest extends TestCase
{
    use RefreshDatabase;

    private Organization $clinic;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clinic = Organization::factory()->create();
        $this->signInToClinic($this->clinic);
    }

    public function test_a_chart_shows_who_they_are_how_to_reach_them_and_is_audited(): void
    {
        $patient = Patient::factory()->for($this->clinic)->create(['first_name' => 'Jordan', 'last_name' => 'Lee']);
        $phone = $patient->phones()->sole();
        $text = PatientMessage::create(['organization_id' => $this->clinic->id, 'patient_id' => $patient->id, 'direction' => Direction::Inbound, 'channel' => Channel::Sms, 'author_type' => MessageAuthor::Patient, 'body' => 'STOP', 'status' => MessageStatus::Received]);
        app(ChangeTextConsent::class)->handle($patient->phones()->with('patient')->get(), $text, false);

        $this->get("/patients/{$patient->ulid}")->assertInertia(fn (Assert $page) => $page
            ->component('patients/Show')
            ->where('patient.name', 'Jordan Lee')
            ->where('phones.0.number', $phone->formatted)
            ->where('phones.0.texts', 'Texted STOP')
            ->where('texts.0.body', 'STOP')
            ->where('consents.0.what', 'Texts')
            ->where('consents.0.granted', false)
            ->where('consents.0.how', 'by text'));

        $this->assertSame(1, AuditLog::where('action', AuditAction::View)->where('subject_id', $patient->id)->count());
    }

    public function test_a_merged_charts_address_leads_to_the_chart_it_joined(): void
    {
        $kept = Patient::factory()->for($this->clinic)->create();
        $duplicate = Patient::factory()->for($this->clinic)->create();
        app(MergePatients::class)->handle($kept, $duplicate);

        $this->get("/patients/{$duplicate->ulid}")->assertRedirect("/patients/{$kept->ulid}");
        $this->get("/patients/{$kept->ulid}")->assertInertia(fn (Assert $page) => $page->where('mergedFrom.0.mrn', $duplicate->mrn));
    }
}
