<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\AuditAction;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\Location;
use App\Models\Organization;
use App\Models\OrganizationSettings;
use App\Models\Patient;
use App\Models\ProgressNote;
use App\Models\Provider;
use App\Models\User;
use App\Services\Pulse\PulseModel;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Progress notes: the notes still to write, a draft saved as it's typed, signed once and final, addenda after. */
class ProgressNotesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $clinic;

    private User $therapist;

    private Provider $provider;

    private Location $location;

    private Patient $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clinic = Organization::factory()->create();
        $this->therapist = $this->signInToClinic($this->clinic, 'provider');
        $this->provider = Provider::factory()->for($this->clinic)->create(['user_id' => $this->therapist->id]);
        $this->location = Location::factory()->for($this->clinic)->create();
        $this->client = Patient::factory()->for($this->clinic)->create(['status' => 'active']);
        $this->setOrganizationSettings($this->clinic, ['notes_from' => now()->subDays(30)->toDateString(), 'note_format' => 'dap']);
    }

    private function visit(int $daysFromNow, AppointmentStatus $status = AppointmentStatus::Confirmed, ?Provider $provider = null): Appointment
    {
        static $hour = 0;
        $startsAt = now()->addDays($daysFromNow)->startOfDay()->addHours(8 + $hour++ % 10);

        return Appointment::factory()->for($this->clinic)->create([
            'patient_id' => $this->client->id, 'provider_id' => ($provider ?? $this->provider)->id, 'location_id' => $this->location->id,
            'starts_at' => $startsAt, 'ends_at' => $startsAt->copy()->addHour(), 'status' => $status,
            'completed_at' => $status === AppointmentStatus::Completed ? $startsAt->copy()->addHour() : null,
            'cancelled_at' => $status === AppointmentStatus::Cancelled ? $startsAt->copy()->subDay() : null,
        ]);
    }

    private function dap(string $data = 'Talked about the week.'): array
    {
        return ['format' => 'dap', 'content' => ['data' => $data, 'assessment' => 'Steady progress; no risk noted.', 'plan' => 'Same time next week.']];
    }

    public function test_the_notes_to_write_are_the_held_visits_without_a_signed_note(): void
    {
        $due = $this->visit(-2);                                       // held, still marked confirmed
        $this->visit(-3, AppointmentStatus::Cancelled);                // not held
        $this->visit(-40, AppointmentStatus::Completed);               // before the clinic's notes began
        $this->visit(2);                                               // ahead
        $signed = $this->visit(-5, AppointmentStatus::Completed);
        $this->put("/visits/{$signed->ulid}/note", $this->dap());
        $this->post("/visits/{$signed->ulid}/note/sign", $this->dap());

        $this->get('/notes')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('notes/Index')
            ->where('provider', $this->provider->ulid)   // a provider sees their own
            ->where('total', 1)
            ->where('visits.data.0.ulid', $due->ulid));
    }

    public function test_the_notes_a_provider_owes_show_on_their_dashboard_and_sidebar(): void
    {
        $this->visit(-2, AppointmentStatus::Completed);
        $this->visit(-1, AppointmentStatus::Completed);
        $this->visit(2);   // still to come: no note owed

        $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page
            ->where('needs', fn ($needs) => collect($needs)->firstWhere('key', 'notes')['count'] === 2)
            ->where('waiting.notes.count', 2));
    }

    public function test_a_draft_is_saved_signed_once_with_every_section_and_then_final(): void
    {
        $visit = $this->visit(-1);
        $this->get("/visits/{$visit->ulid}/note")->assertInertia(fn (Assert $page) => $page->where('note.format', 'dap')->where('canWrite', true));

        $this->put("/visits/{$visit->ulid}/note", ['format' => 'dap', 'content' => ['data' => 'Half written', 'assessment' => '', 'plan' => '']])->assertSessionHasNoErrors();
        $this->post("/visits/{$visit->ulid}/note/sign", ['format' => 'dap', 'content' => ['data' => 'Half written']])
            ->assertSessionHasErrors(['content' => 'Write Assessment, Plan before signing.']);

        $this->post("/visits/{$visit->ulid}/note/sign", $this->dap())->assertRedirect('/notes');
        $note = ProgressNote::sole();
        $this->assertNotNull($note->signed_at);
        $this->assertSame($this->therapist->id, $note->signed_by_user_id);
        $this->assertSame(AppointmentStatus::Completed, $visit->fresh()->status);   // the note says the session happened

        // final: the app refuses, and so does the database
        $this->put("/visits/{$visit->ulid}/note", $this->dap('Changed later'))->assertSessionHasErrors('content');
        $this->expectException(QueryException::class);
        DB::table('progress_notes')->where('id', $note->id)->update(['content' => 'tampered']);
    }

    public function test_after_signing_the_next_note_opens_on_its_own_visit_and_an_addendum_is_kept_apart(): void
    {
        $first = $this->visit(-3);
        $next = $this->visit(-1);

        $this->post("/visits/{$first->ulid}/note/sign", $this->dap('First session'))->assertRedirect("/visits/{$next->ulid}/note");
        $this->get("/visits/{$next->ulid}/note")->assertInertia(fn (Assert $page) => $page
            ->where('note.content', [])   // nothing carried over from the note just signed
            ->where('earlier.0.content.data', 'First session'));

        $this->post("/visits/{$first->ulid}/note/addenda", ['body' => 'Client called to add context.'])->assertSessionHas('success');
        $this->get("/visits/{$first->ulid}/note")->assertInertia(fn (Assert $page) => $page
            ->where('note.content.data', 'First session')
            ->where('note.addenda.0.body', 'Client called to add context.'));
    }

    public function test_the_chart_shows_the_last_note_in_full_and_the_next_note_this_therapist_owes(): void
    {
        $first = $this->visit(-9);
        $second = $this->visit(-5);
        $owedFirst = $this->visit(-3);
        $owed = $this->visit(-1);
        $this->post("/visits/{$first->ulid}/note/sign", $this->dap('First session'));
        $this->post("/visits/{$second->ulid}/note/sign", $this->dap('Second session'));
        $this->visit(-2, AppointmentStatus::Cancelled);   // owes no note
        $before = (int) AuditLog::withoutGlobalScopes()->max('id');

        $this->get("/patients/{$this->client->ulid}")->assertInertia(fn (Assert $page) => $page
            ->where('notes.latest.visit', $second->ulid)
            ->where('notes.latest.format', 'DAP')
            ->where('notes.latest.sections', [
                ['label' => 'Data', 'text' => 'Second session'],
                ['label' => 'Assessment', 'text' => 'Steady progress; no risk noted.'],
                ['label' => 'Plan', 'text' => 'Same time next week.'],
            ])
            ->where('notes.due', ['count' => 2, 'next' => ['ulid' => $owedFirst->ulid, 'when' => $owedFirst->localStart()->format('D, M j')]])   // the oldest first
            ->missing('notes.earlier'));   // the history is the sessions list, each past session with its note

        // only the note whose words were shown is in the audit trail
        $viewed = AuditLog::withoutGlobalScopes()->where('action', AuditAction::View)->where('id', '>', $before)->where('subject_type', 'progress_note')->pluck('subject_id')->all();
        $this->assertSame([$second->note->id], $viewed);

        // a colleague's session owes them the note, not this therapist
        $colleague = Provider::factory()->for($this->clinic)->create(['user_id' => User::factory()->create()->id]);
        $this->visit(-4, provider: $colleague);
        $this->get("/patients/{$this->client->ulid}")->assertInertia(fn (Assert $page) => $page->where('notes.due.count', 2));
    }

    public function test_only_the_visits_provider_writes_and_the_front_desk_never_reads_notes(): void
    {
        $colleague = Provider::factory()->for($this->clinic)->create(['user_id' => User::factory()->create()->id]);
        $theirs = $this->visit(-1, provider: $colleague);
        $this->put("/visits/{$theirs->ulid}/note", $this->dap())->assertForbidden();
        $this->get("/visits/{$theirs->ulid}/note")->assertInertia(fn (Assert $page) => $page->where('canWrite', false));   // read, not write

        $this->signInToClinic($this->clinic, 'front_desk');
        $this->get('/notes')->assertForbidden();
        $this->get("/visits/{$theirs->ulid}/note")->assertForbidden();
        $this->get("/patients/{$this->client->ulid}")->assertInertia(fn (Assert $page) => $page->where('past.0.ulid', $theirs->ulid)->where('past.0.note', null)->where('notes', null));
    }

    public function test_the_calendar_marks_each_held_visit_by_its_note(): void
    {
        $signed = $this->visit(-1, AppointmentStatus::Completed);
        $this->post("/visits/{$signed->ulid}/note/sign", $this->dap());
        $due = $this->visit(-1);
        $this->provider->locations()->attach($this->location->id, ['organization_id' => $this->clinic->id]);   // the calendar shows who works there

        $this->get('/appointments/calendar?view=week&date='.now()->subDay()->toDateString().'&location='.$this->location->ulid)
            ->assertInertia(fn (Assert $page) => $page->where('appointments', fn ($visits) => collect($visits)->pluck('note', 'ulid')->sortKeys()->all() == collect([$signed->ulid => 'signed', $due->ulid => 'due'])->sortKeys()->all()));
    }

    public function test_the_clinic_sets_the_starting_format_and_from_when_notes_are_tracked(): void
    {
        $this->signInToClinic($this->clinic);   // an admin
        $this->get('/settings/notes')->assertInertia(fn (Assert $page) => $page->where('values.note_format', 'dap')->where('values.notes_from', now()->subDays(30)->toDateString()));

        $version = $this->get('/settings/notes')->viewData('page')['props']['version'];
        $this->patch('/settings/notes', ['note_format' => 'birp', 'notes_from' => now()->addDay()->toDateString(), 'note_due_days' => 3, 'ai_note_drafts' => false, 'version' => $version])->assertSessionHasErrors('notes_from');
        $this->patch('/settings/notes', ['note_format' => 'birp', 'notes_from' => now()->toDateString(), 'note_due_days' => 5, 'ai_note_drafts' => true, 'version' => $version])->assertSessionHas('success');

        $this->assertSame('birp', OrganizationSettings::for($this->clinic->id)->note_format->value);
    }

    public function test_a_draft_comes_from_the_providers_own_lines_without_the_clients_name_and_only_when_the_clinic_allows_it(): void
    {
        config(['services.anthropic.key' => 'test-key']);
        $this->client->update(['first_name' => 'Jordan', 'last_name' => 'Reyes']);
        $visit = $this->visit(-1);
        $sent = [];
        $this->app->instance(PulseModel::class, new class($sent) extends PulseModel
        {
            public function __construct(private array &$sent) {}

            public function decide(array $system, string $text, array $schema, int $maxTokens = 2000, string $effort = 'low'): ?array
            {
                $this->sent[] = ['text' => $text, 'sections' => $schema['required']];

                return ['data' => 'The client discussed work stress.', 'assessment' => 'Not addressed in this session.', 'plan' => 'Practice grounding; next week.'];
            }
        });
        $summary = ['format' => 'dap', 'summary' => 'Jordan talked about stress at work; Reyes family visiting. Practiced grounding, homework the same.'];

        $this->postJson("/visits/{$visit->ulid}/note/draft", $summary)->assertForbidden();   // off until the clinic turns it on
        $this->setOrganizationSettings($this->clinic, ['ai_note_drafts' => true]);
        $this->get("/visits/{$visit->ulid}/note")->assertInertia(fn (Assert $page) => $page->where('aiDrafts', true));

        $this->postJson("/visits/{$visit->ulid}/note/draft", $summary)
            ->assertOk()
            ->assertJsonPath('content.data', 'The client discussed work stress.');
        $this->assertSame(['data', 'assessment', 'plan'], $sent[0]['sections']);
        $this->assertStringNotContainsString('Jordan', $sent[0]['text']);
        $this->assertStringNotContainsString('Reyes', $sent[0]['text']);
        $this->assertStringContainsString('the client talked about stress at work', $sent[0]['text']);

        // kept as drafted by AI once it's saved and signed
        $this->post("/visits/{$visit->ulid}/note/sign", [...$this->dap(), 'ai_drafted' => true]);
        $this->assertTrue(ProgressNote::sole()->ai_drafted);
        $this->postJson("/visits/{$visit->ulid}/note/draft", $summary)->assertStatus(409);
    }

    public function test_a_visit_still_to_come_has_no_note_so_signing_cant_complete_it(): void
    {
        $ahead = $this->visit(3);

        $this->put("/visits/{$ahead->ulid}/note", $this->dap())->assertForbidden();
        $this->post("/visits/{$ahead->ulid}/note/sign", $this->dap())->assertForbidden();
        $this->assertSame(AppointmentStatus::Confirmed, $ahead->fresh()->status);   // its time stays taken
        $this->get("/visits/{$ahead->ulid}/note")->assertInertia(fn (Assert $page) => $page->where('canWrite', false)->where('isHeld', false));
    }

    public function test_switching_format_in_a_draft_loses_no_text_and_the_signed_note_keeps_only_its_format(): void
    {
        $visit = $this->visit(-1);
        $this->put("/visits/{$visit->ulid}/note", ['format' => 'soap', 'content' => ['subjective' => 'Said the week was hard.', 'plan' => 'Next week.']]);
        $this->put("/visits/{$visit->ulid}/note", ['format' => 'dap', 'content' => ['subjective' => 'Said the week was hard.', 'data' => 'Talked about work.', 'plan' => 'Next week.']]);
        $this->assertSame('Said the week was hard.', ProgressNote::sole()->content['subjective']);   // kept while it's a draft

        $this->post("/visits/{$visit->ulid}/note/sign", ['format' => 'dap', 'content' => ['subjective' => 'Said the week was hard.', ...$this->dap()['content']]]);
        $this->assertSame(['data', 'assessment', 'plan'], array_keys(ProgressNote::sole()->content));
    }
}
