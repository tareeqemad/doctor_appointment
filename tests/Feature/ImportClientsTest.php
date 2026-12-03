<?php

namespace Tests\Feature;

use App\Actions\Imports\CheckPatientImport;
use App\Actions\Settings\InstallDefaultConstants;
use App\Enums\ImportStatus;
use App\Enums\PatientStatus;
use App\Jobs\RunImportCheck;
use App\Models\DataImport;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientConsent;
use App\Models\Provider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Settings → Import clients: a list from another system, matched, checked, then imported. */
class ImportClientsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $clinic;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clinic = Organization::factory()->create();
        $this->signInToClinic($this->clinic);
    }

    private function upload(string $csv): DataImport
    {
        $this->post('/settings/import', ['source_system' => 'SessionsHealth', 'file' => UploadedFile::fake()->createWithContent('clients.csv', $csv)])->assertRedirect();

        return DataImport::latest('id')->firstOrFail();
    }

    /** @return array<string, int> rows by status, as the page counts them */
    private function counts(DataImport $import): array
    {
        $counts = CheckPatientImport::counts($import);
        ksort($counts);

        return $counts;
    }

    public function test_a_list_is_matched_checked_and_imported_with_texts_only_where_the_client_agreed(): void
    {
        $this->setOrganizationSettings($this->clinic, ['people_term' => 'client']);   // the problems speak the clinic's word
        $known = Patient::factory()->for($this->clinic)->create(['first_name' => 'Avery', 'last_name' => 'Collins', 'date_of_birth' => '1988-06-14']);
        $import = $this->upload(implode("\n", [
            "\u{FEFF}Client ID,First Name,Last Name,DOB,Mobile,Email,State,SMS Consent",
            'C-1,jordan,reyes,03/21/1987,(801) 555-0177,Jordan@Example.com,Utah,Yes',
            'C-2,Sam,Lee,1990-02-30,(801) 555-0178,,UT,yes',           // no such date
            'C-3,Avery,Collins,6/14/1988,(801) 555-0179,,UT,no',       // already on file
            'C-4,Jordan,Reyes,03/21/1987,(801) 555-0177,,UT,yes',      // twice in the list
            'C-5,Morgan,Ellis,11/02/75,(800) 555-0100,not-an-email,CA,yes',   // a toll-free number can't take texts
            '',
        ]));

        // the columns are recognised from their names
        $this->get("/settings/import/{$import->id}")->assertInertia(fn (Assert $page) => $page
            ->where('current.columns.0.field', 'external_id')
            ->where('current.columns.3.field', 'date_of_birth')
            ->where('current.columns.7.field', 'texts_allowed'));

        $mapping = ['Client ID' => 'external_id', 'First Name' => 'first_name', 'Last Name' => 'last_name', 'DOB' => 'date_of_birth', 'Mobile' => 'phone', 'Email' => 'email', 'State' => 'state', 'SMS Consent' => 'texts_allowed'];
        $this->post("/settings/import/{$import->id}/check", ['mapping' => $mapping])->assertSessionHas('success');
        $this->assertSame(['failed' => 1, 'pending' => 2, 'skipped' => 2], $this->counts($import));
        $this->get("/settings/import/{$import->id}")->assertInertia(fn (Assert $page) => $page
            ->where('current.problems.0', ['line' => 3, 'status' => 'failed', 'why' => 'Can\'t read the date of birth "1990-02-30"'])
            ->where('current.problems.1.why', "Already on file ({$known->mrn})")
            ->where('current.problems.2.why', 'Same client as line 2'));

        $this->post("/settings/import/{$import->id}/run")->assertSessionHas('success');

        $this->assertSame(ImportStatus::Done, $import->fresh()->status);
        $jordan = Patient::where('last_name', 'Reyes')->sole();
        $this->assertSame('Jordan', $jordan->first_name);
        $this->assertSame('1987-03-21', $jordan->date_of_birth->toDateString());
        $this->assertTrue($jordan->phones()->sole()->can_receive_sms);
        $this->assertSame('jordan@example.com', $jordan->emails()->sole()->email);
        $morgan = Patient::where('last_name', 'Ellis')->sole();
        $this->assertSame('1975-11-02', $morgan->date_of_birth->toDateString());
        $this->assertFalse($morgan->phones()->sole()->can_receive_sms);   // agreed, but the number can't take texts
        $this->assertSame(0, $morgan->emails()->count());
        $this->assertSame(1, PatientConsent::where('source', 'import')->count());
        $this->assertNotSame($jordan->mrn, $morgan->mrn);
        $this->assertSame('C-3', $known->identifiers()->sole()->value);   // already on file: linked to the old id
        $this->assertSame('C-1', $jordan->identifiers()->sole()->value);

        // the next list from the same system remembers the matching
        $next = $this->upload("Client ID,First Name,Last Name,DOB\nC-9,Riley,Stone,01/01/1980");
        $this->get("/settings/import/{$next->id}")->assertInertia(fn (Assert $page) => $page->where('current.columns.0.field', 'external_id'));
    }

    public function test_a_list_with_nothing_wrong_is_checked_before_it_can_be_imported(): void
    {
        $import = $this->upload("Internal ID,First Name,Last Name,Birth Date\nSH00019,Riley,Stone,2/2/1990");
        $this->get("/settings/import/{$import->id}")->assertInertia(fn (Assert $page) => $page->where('current.checked', false));
        $this->post("/settings/import/{$import->id}/run")->assertStatus(422);   // not checked yet: nothing starts

        $this->post("/settings/import/{$import->id}/check", ['mapping' => ['Internal ID' => 'external_id', 'First Name' => 'first_name', 'Last Name' => 'last_name', 'Birth Date' => 'date_of_birth']]);

        $this->get("/settings/import/{$import->id}")->assertInertia(fn (Assert $page) => $page->where('current.checked', true)->where('current.counts.pending', 1));
        $this->post("/settings/import/{$import->id}/run")->assertSessionHas('success');
        $this->assertSame('Stone', Patient::sole()->last_name);
    }

    public function test_the_same_list_imported_twice_makes_each_chart_once(): void
    {
        $list = "Internal ID,First Name,Last Name,Birth Date\nSH00019,Riley,Stone,2/2/1990\nSH00020,Avery,Brooks,5/5/1985";
        $mapping = ['Internal ID' => 'external_id', 'First Name' => 'first_name', 'Last Name' => 'last_name', 'Birth Date' => 'date_of_birth'];
        [$first, $second] = [$this->upload($list), $this->upload($list)];
        $this->post("/settings/import/{$first->id}/check", ['mapping' => $mapping]);
        $this->post("/settings/import/{$second->id}/check", ['mapping' => $mapping]);   // both checked before either ran

        $this->post("/settings/import/{$first->id}/run");
        $this->post("/settings/import/{$second->id}/run");

        $this->assertSame(2, Patient::count());
        $this->get("/settings/import/{$second->id}")->assertInertia(fn (Assert $page) => $page->where('current.problems.0.why', fn (string $why) => str_starts_with($why, 'Already on file')));
    }

    public function test_a_list_that_stopped_partway_imports_the_rest(): void
    {
        $import = $this->upload("First Name,Last Name,Birth Date\nRiley,Stone,2/2/1990");
        $this->post("/settings/import/{$import->id}/check", ['mapping' => ['First Name' => 'first_name', 'Last Name' => 'last_name', 'Birth Date' => 'date_of_birth']]);
        $import->refresh()->update(['status' => ImportStatus::Importing, 'settings' => [...$import->settings, 'done_rows' => 0]]);
        $this->get("/settings/import/{$import->id}")->assertInertia(fn (Assert $page) => $page->where('current.importing', ['done' => 0, 'of' => 1]));   // how far it is
        $import->update(['status' => ImportStatus::Failed]);   // the job stopped

        $this->post("/settings/import/{$import->id}/run")->assertSessionHas('success');
        $this->assertSame(ImportStatus::Done, $import->fresh()->status);
        $this->assertSame(1, Patient::count());
    }

    public function test_a_list_is_checked_in_the_background_and_nothing_imports_until_the_check_is_done(): void
    {
        Queue::fake();
        $import = $this->upload("First Name,Last Name,Birth Date\nRiley,Stone,2/2/1990\nAvery,Brooks,5/5/1985");
        $this->post("/settings/import/{$import->id}/check", ['mapping' => ['First Name' => 'first_name', 'Last Name' => 'last_name', 'Birth Date' => 'date_of_birth']])->assertSessionHas('success');

        Queue::assertPushed(RunImportCheck::class);
        $this->get("/settings/import/{$import->id}")->assertInertia(fn (Assert $page) => $page->where('current.checked', false)->where('current.checking', ['done' => 0, 'of' => 2]));
        $this->post("/settings/import/{$import->id}/run")->assertStatus(409);   // still checking
        $this->post("/settings/import/{$import->id}/check", ['mapping' => ['First Name' => 'first_name', 'Last Name' => 'last_name', 'Birth Date' => 'date_of_birth']])->assertStatus(409);   // one check at a time

        (new RunImportCheck($this->clinic->id, $import->id))->failed(new \RuntimeException('stopped'));   // a check that stops decides nothing
        $this->get("/settings/import/{$import->id}")->assertInertia(fn (Assert $page) => $page->where('current.checked', false)->where('current.check_stopped', true)->where('current.checking', null));

        $this->post("/settings/import/{$import->id}/check", ['mapping' => ['First Name' => 'first_name', 'Last Name' => 'last_name', 'Birth Date' => 'date_of_birth']]);
        app()->call([new RunImportCheck($this->clinic->id, $import->id), 'handle']);
        $this->get("/settings/import/{$import->id}")->assertInertia(fn (Assert $page) => $page->where('current.checked', true)->where('current.check_stopped', false)->where('current.counts.pending', 2));
    }

    public function test_how_a_client_found_the_clinic_is_read_from_the_list(): void
    {
        (new InstallDefaultConstants)->handle($this->clinic);
        $import = $this->upload("Name,DOB,Referral Source\nJordan Reyes,03/21/1987,psychology today\nSam Lee,04/02/1990,Dr. Kim (PCP)\nRiley Stone,01/01/1980,");

        $this->get("/settings/import/{$import->id}")->assertInertia(fn (Assert $page) => $page->where('current.columns.2.field', 'referral'));
        $this->post("/settings/import/{$import->id}/check", ['mapping' => ['Name' => 'full_name', 'DOB' => 'date_of_birth', 'Referral Source' => 'referral']]);
        $this->post("/settings/import/{$import->id}/run");

        $this->assertSame('psychology_today', Patient::where('last_name', 'Reyes')->sole()->referral_source);
        $sam = Patient::where('last_name', 'Lee')->sole();
        $this->assertSame(['other', 'Dr. Kim (PCP)'], [$sam->referral_source, $sam->referral_note]);   // not one of the clinic's sources: kept in its words
        $this->assertNull(Patient::where('last_name', 'Stone')->sole()->referral_source);
    }

    public function test_who_sees_each_client_and_whether_they_still_come_are_read_from_the_list(): void
    {
        $danielle = Provider::factory()->for($this->clinic)->create(['first_name' => 'Danielle', 'last_name' => 'Szasz', 'credential_suffix' => 'LMFT']);
        $import = $this->upload("Client,DOB,Practitioner,Status\nJordan Reyes,03/21/1987,\"Danielle Szasz, LMFT\",Active\nSam Lee,04/02/1990,\"Szasz, Danielle\",Inactive\nRiley Stone,01/01/1980,Someone Else,");

        $this->get("/settings/import/{$import->id}")->assertInertia(fn (Assert $page) => $page->where('current.columns.2.field', 'provider')->where('current.columns.3.field', 'status'));
        $this->post("/settings/import/{$import->id}/check", ['mapping' => ['Client' => 'full_name', 'DOB' => 'date_of_birth', 'Practitioner' => 'provider', 'Status' => 'status']]);
        $this->post("/settings/import/{$import->id}/run");

        $this->assertSame([$danielle->id, PatientStatus::Active], [Patient::firstWhere('last_name', 'Reyes')->primary_provider_id, Patient::firstWhere('last_name', 'Reyes')->status]);
        $this->assertSame([$danielle->id, PatientStatus::Inactive], [Patient::firstWhere('last_name', 'Lee')->primary_provider_id, Patient::firstWhere('last_name', 'Lee')->status]);
        $this->assertNull(Patient::firstWhere('last_name', 'Stone')->primary_provider_id);   // no provider of that name: set by hand
    }

    public function test_a_sessions_health_list_comes_in_as_its_template_writes_it(): void
    {
        $danielle = Provider::factory()->for($this->clinic)->create(['first_name' => 'Danielle', 'last_name' => 'Szasz', 'credential_suffix' => 'LMFT']);
        $import = $this->upload(implode("\n", [
            'Internal ID,Type,First Name,Last Name,Birth Date,Sex,Email,Phone Number,Street Address,City,State,Zip Code,Diagnosis,Active,Assigned Practitioner',
            'SH00011,Individual,Jordan,Reyes,03/21/1987,Female,jordan@example.com,(801) 555-0177,12 Elm St,Salt Lake City,UT,84101,F41.1,TRUE,Danielle Szasz',
            'SH00012,Individual,Sam,Lee,04/02/1990,Prefer not to say,,,,,CA,,,FALSE,Danielle Szasz',
            'SH00013,Couple / Family / Conjoint,Reyes,,,,,,,,,,,TRUE,Danielle Szasz',
        ]));

        $this->get("/settings/import/{$import->id}")->assertInertia(fn (Assert $page) => $page
            ->where('current.columns.0.field', 'external_id')->where('current.columns.1.field', 'chart_type')->where('current.columns.4.field', 'date_of_birth')
            ->where('current.columns.8.field', 'street')->where('current.columns.11.field', 'zip')->where('current.columns.12.field', null)
            ->where('current.columns.13.field', 'status')->where('current.columns.14.field', 'provider'));
        $mapping = collect(['Internal ID' => 'external_id', 'Type' => 'chart_type', 'First Name' => 'first_name', 'Last Name' => 'last_name', 'Birth Date' => 'date_of_birth', 'Sex' => 'sex', 'Email' => 'email', 'Phone Number' => 'phone',
            'Street Address' => 'street', 'City' => 'city', 'State' => 'state', 'Zip Code' => 'zip', 'Active' => 'status', 'Assigned Practitioner' => 'provider'])->all();
        $this->post("/settings/import/{$import->id}/check", ['mapping' => $mapping]);
        $this->assertSame(['failed' => 1, 'pending' => 2], $this->counts($import));
        $this->post("/settings/import/{$import->id}/run");

        $jordan = Patient::firstWhere('last_name', 'Reyes');
        $this->assertSame([$danielle->id, PatientStatus::Active, '12 Elm St', 'Salt Lake City', '84101'], [$jordan->primary_provider_id, $jordan->status, $jordan->addresses()->sole()->address_line1, $jordan->addresses()->sole()->city, $jordan->addresses()->sole()->postal_code]);
        $this->assertSame(PatientStatus::Inactive, Patient::firstWhere('last_name', 'Lee')->status);   // Active: FALSE
        $this->assertSame('SH00011', $jordan->identifiers()->sole()->value);
    }

    public function test_a_list_is_imported_with_its_own_matching_names_as_written_and_dates_as_they_come(): void
    {
        Provider::factory()->for($this->clinic)->create(['first_name' => 'Danielle', 'last_name' => 'Szasz', 'credential_suffix' => 'LMFT']);
        $first = $this->upload("First Name,Last Name,Birth Date,Active\nOld,Client,1/1/1980,TRUE");
        $this->post("/settings/import/{$first->id}/check", ['mapping' => ['First Name' => 'first_name', 'Last Name' => 'last_name', 'Birth Date' => 'date_of_birth', 'Active' => 'status']]);

        // the next list from the same system: other columns, and "Active" left out this time
        $next = $this->upload(implode("\n", [
            'First,Last,DOB,Active,Clinician',
            'Sean,McDonald,3/1/1987,FALSE,Dr. Danielle Szasz',
            "MARY,O'BRIEN,1987-3-21,TRUE,\"Szasz, Danielle, LMFT\"",
            'Leann,Typo,03/21/2087,TRUE,Danielle Szasz LMFT',
        ]));
        $this->post("/settings/import/{$next->id}/check", ['mapping' => ['First' => 'first_name', 'Last' => 'last_name', 'DOB' => 'date_of_birth', 'Clinician' => 'provider']]);
        $this->assertSame(['failed' => 1, 'pending' => 2], $this->counts($next));   // a birth date ahead is a typo, not 1987
        $this->post("/settings/import/{$next->id}/run")->assertSessionHas('success');

        $sean = Patient::firstWhere('last_name', 'McDonald');   // as written, not "Mcdonald"
        $this->assertSame(['1987-03-01', PatientStatus::Active], [$sean->date_of_birth->toDateString(), $sean->status]);   // "Active" wasn't part of this list's matching
        $this->assertNotNull($sean->primary_provider_id);
        $mary = Patient::firstWhere('first_name', 'Mary');   // all in capitals: put in title case
        $this->assertSame(["O'brien", '1987-03-21'], [$mary->last_name, $mary->date_of_birth->toDateString()]);
        $this->assertNotNull($mary->primary_provider_id);
    }

    public function test_a_list_needs_a_name_and_a_date_of_birth(): void
    {
        $import = $this->upload("Name,Phone\nJordan Reyes,8015550177");

        $this->post("/settings/import/{$import->id}/check", ['mapping' => ['Name' => 'full_name', 'Phone' => 'phone']])
            ->assertSessionHasErrors(['mapping' => 'Choose the column with the date of birth.']);
    }

    public function test_only_an_admin_imports(): void
    {
        $this->signInToClinic($this->clinic, 'front_desk');

        $this->get('/settings/import')->assertForbidden();
    }
}
