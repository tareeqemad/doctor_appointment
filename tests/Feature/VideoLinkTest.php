<?php

namespace Tests\Feature;

use App\Enums\AppointmentStatus;
use App\Enums\VisitMode;
use App\Models\Appointment;
use App\Models\Organization;
use App\Models\Provider;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Where a video session is joined: its own meeting link, else its provider's room; only once it is going
 * ahead; open from the join reminder (minutes before) until a little after it ends. Staff change a
 * session's own link from the calendar.
 */
class VideoLinkTest extends TestCase
{
    use RefreshDatabase;

    private Organization $clinic;

    private Provider $provider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2027-03-01 14:00', 'UTC'));
        $this->clinic = Organization::factory()->create();
        $this->signInToClinic($this->clinic);
        $this->provider = Provider::factory()->for($this->clinic)->create(['telehealth_url' => 'https://doxy.me/dr-hart']);
    }

    private int $booked = 0;

    /** A confirmed video session with the provider: the first an hour from now, each next one a day later (one at a time). */
    private function videoSession(array $more = []): Appointment
    {
        $startsAt = now()->addDays($this->booked++)->addHour();

        return Appointment::factory()->for($this->clinic)->create([
            'provider_id' => $this->provider->id, 'visit_mode' => VisitMode::Telehealth,
            'starts_at' => $startsAt, 'ends_at' => $startsAt->copy()->addHour(), ...$more,
        ]);
    }

    public function test_a_session_is_joined_from_its_own_link_else_its_providers_room_and_only_once_it_is_going_ahead(): void
    {
        $this->assertSame('https://doxy.me/dr-hart', $this->videoSession()->videoUrl());
        $this->assertSame('https://zoom.us/j/42', $this->videoSession(['video_url' => 'https://zoom.us/j/42'])->videoUrl());

        $this->assertNull($this->videoSession(['visit_mode' => VisitMode::InPerson])->videoUrl());
        $this->assertNull($this->videoSession(['status' => AppointmentStatus::Requested])->videoUrl());   // may still be declined
        $this->assertNull($this->videoSession(['status' => AppointmentStatus::Cancelled, 'cancelled_at' => now()])->videoUrl());
    }

    public function test_its_video_opens_with_the_join_reminder_and_closes_a_little_after_it_ends(): void
    {
        $session = $this->videoSession();

        $this->assertFalse($session->isVideoOpen());   // an hour before
        $this->assertTrue($session->isVideoOpen(now()->addMinutes(50)));   // 10 minutes before
        $this->assertTrue($session->isVideoOpen(now()->addHours(2)->addMinutes(Appointment::VIDEO_OPEN_AFTER_MINUTES)));
        $this->assertFalse($session->isVideoOpen(now()->addHours(2)->addMinutes(Appointment::VIDEO_OPEN_AFTER_MINUTES + 1)));
        $this->assertSame('9:50 AM', $session->videoForClient($session->patient)['video_opens']);   // the client's time (New York)
    }

    public function test_staff_give_a_session_its_own_link_from_the_calendar_and_clearing_it_goes_back_to_the_room(): void
    {
        $session = $this->videoSession();

        $this->patch("/appointments/{$session->ulid}/video", ['video_url' => 'http://zoom.us/j/42'])->assertSessionHasErrors(['video_url' => 'Use the full https:// link to the meeting.']);
        $this->patch("/appointments/{$session->ulid}/video", ['video_url' => 'https://zoom.us/j/42'])->assertSessionHas('success');
        $this->assertSame('https://zoom.us/j/42', $session->fresh()->videoUrl());

        $this->patch("/appointments/{$session->ulid}/video", ['video_url' => null])->assertSessionHas('success');
        $this->assertSame('https://doxy.me/dr-hart', $session->fresh()->videoUrl());

        $inPerson = $this->videoSession(['visit_mode' => VisitMode::InPerson]);
        $this->patch("/appointments/{$inPerson->ulid}/video", ['video_url' => 'https://zoom.us/j/42'])->assertConflict();
        $over = $this->videoSession(['starts_at' => now()->subHours(2), 'ends_at' => now()->subHour(), 'status' => AppointmentStatus::Completed, 'completed_at' => now()->subHour()]);
        $this->patch("/appointments/{$over->ulid}/video", ['video_url' => 'https://zoom.us/j/42'])->assertConflict();
    }

    public function test_the_calendar_offers_the_sessions_own_link(): void
    {
        $session = $this->videoSession(['video_url' => 'https://zoom.us/j/42']);
        $this->provider->locations()->attach($session->location_id, ['organization_id' => $this->clinic->id]);   // works there: its column shows

        $this->get('/appointments/calendar?date='.now('America/New_York')->toDateString()."&location={$session->location->ulid}")->assertInertia(fn (Assert $page) => $page
            ->where('appointments.0.ulid', $session->ulid)
            ->where('appointments.0.telehealth_url', 'https://zoom.us/j/42')
            ->where('appointments.0.video_url', 'https://zoom.us/j/42')
            ->where('appointments.0.can_change_video_link', true));
    }
}
