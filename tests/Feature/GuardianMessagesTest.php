<?php

namespace Tests\Feature;

use App\Actions\Messages\MessagePatient;
use App\Actions\Messages\ReceiveText;
use App\Enums\Channel;
use App\Enums\MessageStatus;
use App\Enums\MinorMessages;
use App\Enums\TaskType;
use App\Mail\PatientEmail;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientContact;
use App\Models\PatientMessage;
use App\Models\Task;
use App\Services\Sms\InboundText;
use App\Services\SmsService;
use App\Support\BlindIndex;
use App\Support\Messaging\PatientNotice;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** What the clinic tells a client under 18 reaches their guardian, them, or both, as their clinic or chart says; a guardian's reply finds the client. */
class GuardianMessagesTest extends TestCase
{
    use RefreshDatabase;

    private Organization $clinic;

    /** @var list<array{to: string, body: string}> */
    private array $texts = [];

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->travelTo('2027-03-01 16:00:00');
        $this->clinic = Organization::factory()->create(['name' => 'Calm Mind']);
        $this->signInToClinic($this->clinic);
        app(TenantContext::class)->enter($this->clinic->id);   // the actions run here as in a request or a chore: inside the clinic
        $this->mock(SmsService::class)->shouldReceive('send')->andReturnUsing(fn (int $organizationId, string $to, string $body) => ($this->texts[] = compact('to', 'body')) ? 'sms-'.count($this->texts) : '');
    }

    /** A client of this age who takes texts, and their guardian, who agreed to what's given. */
    private function minor(int $age, array $guardian = []): Patient
    {
        $client = Patient::factory()->for($this->clinic)->create(['first_name' => 'Maya', 'date_of_birth' => now()->subYears($age)->subMonth()]);
        $client->phones()->sole()->update(['number' => '+18015550142', 'can_receive_sms' => true]);
        $client->contacts()->create(['is_guardian' => true, 'full_name' => 'Ana Lopez', 'relationship' => 'parent', 'phone' => '+18015550160', 'texts_agreed_at' => now(), ...$guardian]);

        return $client;
    }

    private function tell(Patient $client, bool $mustReach = false): ?PatientMessage
    {
        return app(MessagePatient::class)->handle($client, new PatientNotice(clinic: 'Calm Mind', subject: 'Your appointment', body: 'You have an appointment Tue, Mar 2 at 9:00 AM.', withOptOut: true), mustReach: $mustReach);
    }

    public function test_a_teen_and_their_guardian_each_get_it_the_guardian_told_who_its_about(): void
    {
        $maya = $this->minor(15);   // the clinic's way for a teen: both

        $this->tell($maya);

        $this->assertSame(['+18015550142', '+18015550160'], array_column($this->texts, 'to'));
        $this->assertSame('Calm Mind: You have an appointment Tue, Mar 2 at 9:00 AM. Reply STOP to opt out.', $this->texts[0]['body']);
        $this->assertSame('Calm Mind: For Maya: You have an appointment Tue, Mar 2 at 9:00 AM. Reply STOP to opt out.', $this->texts[1]['body']);
        $toGuardian = PatientMessage::whereNotNull('patient_contact_id')->sole();
        $this->assertSame([$maya->id, MessageStatus::Sent], [$toGuardian->patient_id, $toGuardian->status]);   // in Maya's file

        $this->get("/patients/{$maya->ulid}")->assertInertia(fn (Assert $page) => $page->where('texts.1.to', 'Ana Lopez (guardian)'));
    }

    public function test_a_child_is_told_only_through_their_guardian_and_a_teen_who_consents_alone_only_themselves(): void
    {
        $child = $this->minor(9);   // the clinic's way for a child: the guardian

        $this->tell($child);

        $this->assertSame(['+18015550160'], array_column($this->texts, 'to'));

        $this->texts = [];
        $teen = $this->minor(16);
        $teen->update(['minor_messages' => MinorMessages::Client]);   // their chart: them alone
        $this->tell($teen->fresh());

        $this->assertSame(['+18015550142'], array_column($this->texts, 'to'));
    }

    public function test_a_guardian_who_agreed_only_to_emails_is_emailed(): void
    {
        $maya = $this->minor(9, ['texts_agreed_at' => null, 'email' => 'ana@example.com', 'emails_agreed_at' => now()]);

        $this->tell($maya);

        $this->assertSame([], $this->texts);
        Mail::assertSent(PatientEmail::class, fn (PatientEmail $mail) => $mail->hasTo('ana@example.com') && $mail->notice->subject === 'For Maya: Your appointment');
        $this->assertSame(Channel::Email, PatientMessage::sole()->channel);
    }

    public function test_what_must_reach_a_child_with_no_guardian_to_reach_becomes_a_call(): void
    {
        $maya = $this->minor(9, ['texts_agreed_at' => null]);   // she agreed to nothing yet

        $this->assertNull($this->tell($maya, mustReach: true));

        $this->assertSame([], $this->texts);   // never to the child instead
        $call = Task::where('task_type', TaskType::Callback)->where('patient_id', $maya->id)->sole();
        $this->assertStringContainsString('no guardian who takes texts or emails', $call->title);
    }

    public function test_a_guardians_reply_finds_the_client_and_their_stop_stops_their_texts(): void
    {
        $maya = $this->minor(15);

        $reply = app(ReceiveText::class)->handle(new InboundText(from: '+18015550160', to: '+18015550100', body: 'Can we move it to Thursday?', providerId: 'in-1'));

        $guardian = PatientContact::sole();
        $this->assertSame([$maya->id, $guardian->id], [$reply->patient_id, $reply->patient_contact_id]);

        app(ReceiveText::class)->handle(new InboundText(from: '+18015550160', to: '+18015550100', body: 'STOP', providerId: 'in-2'));
        $this->assertFalse($guardian->fresh()->takesTexts());
        $this->assertTrue($maya->phones()->sole()->can_receive_sms);   // Maya's own number is hers to stop

        $this->texts = [];
        $this->tell($maya->fresh());
        $this->assertSame(['+18015550142'], array_column($this->texts, 'to'));
    }

    public function test_a_waiting_message_to_a_guardian_who_since_stopped_fails_and_a_removed_one_leaves_it_in_the_file(): void
    {
        $maya = $this->minor(9);
        $waiting = PatientMessage::create(['organization_id' => $this->clinic->id, 'patient_id' => $maya->id, 'patient_contact_id' => PatientContact::sole()->id, 'direction' => 'outbound', 'channel' => 'sms', 'author_type' => 'system', 'body' => 'Calm Mind: For Maya: …', 'status' => MessageStatus::Queued, 'send_after' => now()->subMinute()]);
        PatientContact::sole()->update(['texts_agreed_at' => null]);

        $this->artisan('messages:send-queued')->assertSuccessful();

        $this->assertSame(MessageStatus::Failed, $waiting->fresh()->status);
        $this->assertSame([], $this->texts);

        PatientContact::sole()->delete();
        $this->assertNull($waiting->fresh()->patient_contact_id);   // still Maya's
        $this->assertSame($maya->id, $waiting->fresh()->patient_id);
    }

    public function test_a_child_with_no_guardian_on_file_yet_still_gets_their_messages(): void
    {
        $maya = $this->minor(9);
        $maya->guardians()->delete();   // a chart from before guardians

        $this->tell($maya);

        $this->assertSame(['+18015550142'], array_column($this->texts, 'to'));   // nothing stops silently
        $this->get("/patients/{$maya->ulid}")->assertInertia(fn (Assert $page) => $page->where('patient.minor_messages', 'Them, until a guardian is added'));
    }

    public function test_a_client_who_turns_18_goes_to_the_front_desk_once_and_their_guardians_number_no_longer_opens_their_chart(): void
    {
        $maya = $this->minor(17, ['phone' => '+18015550160']);
        $maya->update(['date_of_birth' => now()->subYears(18)->addDay()]);   // 18 tomorrow
        $this->assertSame(1, Patient::onNumber(BlindIndex::phone('+18015550160'))->count());

        $this->artisan('clients:coming-of-age')->assertSuccessful();
        $this->assertSame(0, Task::where('task_type', TaskType::ComingOfAge)->count());

        $this->travel(1)->days();
        $this->artisan('clients:coming-of-age')->assertSuccessful();
        $this->artisan('clients:coming-of-age')->assertSuccessful();

        $task = Task::where('task_type', TaskType::ComingOfAge)->sole();
        $this->assertSame($maya->id, $task->patient_id);
        $this->assertSame(0, Patient::onNumber(BlindIndex::phone('+18015550160'))->count());   // a parent's number no longer finds an adult
        $this->assertNull($maya->fresh()->messagesGoTo());   // to her alone
    }
}
