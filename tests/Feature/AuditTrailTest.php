<?php

namespace Tests\Feature;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The HIPAA audit trail: who signed in, searched and changed the patient file (docs/DATABASE.md §6). */
class AuditTrailTest extends TestCase
{
    use RefreshDatabase;

    public function test_signing_in_is_logged_without_a_clinic(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $line = AuditLog::where('action', AuditAction::Login)->sole();
        $this->assertSame($user->id, $line->user_id);
        $this->assertNull($line->organization_id);
    }

    public function test_changing_a_patient_logs_which_fields_changed_but_not_their_values(): void
    {
        $patient = Patient::factory()->create(['first_name' => 'Jane']);
        $editor = $this->signInToClinic($patient->organization);

        $patient->update(['first_name' => 'Janet']);

        $line = AuditLog::where('action', AuditAction::Update)->sole();
        $this->assertSame($editor->id, $line->user_id);
        $this->assertSame($patient->id, $line->patient_id);
        $this->assertSame(['fields' => ['first_name']], $line->changes);
    }

    public function test_a_patient_search_is_logged_with_its_filters(): void
    {
        $clinic = Organization::factory()->create();
        $this->signInToClinic($clinic);

        $this->post('/patients/filter', ['search' => 'Jane']);

        $line = AuditLog::where('action', AuditAction::Search)->sole();
        $this->assertSame($clinic->id, $line->organization_id);
        $this->assertSame(['filters' => ['search' => 'Jane']], $line->changes);
    }

    public function test_each_line_is_chained_to_the_clinics_previous_line(): void
    {
        $patient = Patient::factory()->create();
        $patient->update(['first_name' => 'Janet']);
        $patient->update(['first_name' => 'Jan']);

        $lines = DB::table('audit_logs')->where('organization_id', $patient->organization_id)->orderBy('id')->get();

        $this->assertNull($lines[0]->previous_row_hash);
        $this->assertSame($lines[0]->row_hash, $lines[1]->previous_row_hash);
        $this->assertSame($lines[1]->row_hash, $lines[2]->previous_row_hash);
        $this->assertSame(64, strlen($lines[2]->row_hash));
    }
}
