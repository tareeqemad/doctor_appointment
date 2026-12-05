<?php

namespace Tests\Feature;

use App\Actions\Identity\SendBookingCode;
use App\Actions\Settings\InstallDefaultConstants;
use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use App\Enums\ApprovalPolicy;
use App\Enums\AutoApprovalReason;
use App\Enums\BlockType;
use App\Enums\ConsentType;
use App\Enums\TaskType;
use App\Http\Requests\Booking\BookOnlineRequest;
use App\Models\Appointment;
use App\Models\AppointmentType;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\Provider;
use App\Models\ScheduleTemplate;
use App\Models\Task;
use App\Models\VerificationCode;
use App\Services\SmsService;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** The clinic's public booking page: patients book themselves, no account. */
class OnlineBookingTest extends TestCase
{
    use RefreshDatabase;

    private Organization $clinic;

    private Location $location;

    private Provider $provider;

    private AppointmentType $consult;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2027-03-01 06:00', 'UTC'));

        $this->clinic = Organization::factory()->create(['name' => 'The Calm Mind Group']);
        $this->location = Location::factory()->for($this->clinic)->create(['timezone' => 'America/Denver']);
        $this->provider = Provider::factory()->for($this->clinic)->create(['first_name' => 'Dana', 'last_name' => 'Hart', 'credential_suffix' => 'LMFT']);
        $this->provider->locations()->attach($this->location->id, ['organization_id' => $this->clinic->id]);
        $this->consult = AppointmentType::factory()->for($this->clinic)->create(['name' => 'Free consultation', 'code' => 'CONSULT', 'default_duration_minutes' => 15, 'allowed_visit_mode' => 'either', 'can_patient_book' => true]);
        $this->consult->providers()->attach($this->provider->id, ['organization_id' => $this->clinic->id]);
        AppointmentType::factory()->for($this->clinic)->create(['name' => 'Therapy session', 'code' => 'THERAPY']); // staff only

        $week = ScheduleTemplate::factory()->create(['organization_id' => $this->clinic->id, 'provider_id' => $this->provider->id, 'location_id' => $this->location->id, 'starts_on' => '2027-02-28']);
        foreach (range(1, 5) as $day) {
            $week->blocks()->create(['organization_id' => $this->clinic->id, 'day_of_week' => $day, 'start_time' => '09:00', 'end_time' => '10:00', 'block_type' => BlockType::Open, 'can_patient_book' => true]);
            $week->blocks()->create(['organization_id' => $this->clinic->id, 'day_of_week' => $day, 'start_time' => '10:00', 'end_time' => '12:00', 'block_type' => BlockType::Open]);
        }

        $this->texts = new \ArrayObject;
        $this->mock(SmsService::class)->shouldReceive('send')->andReturnUsing(fn (int $organizationId, string $to, string $body) => ($this->texts[] = ['to' => $to, 'body' => $body]) ? 'sms-'.count($this->texts) : '');
    }

    private function url(string $path = ''): string
    {
        return "/book/{$this->clinic->ulid}{$path}";
    }

    private function booking(array $overrides = []): array
    {
        return [
            'type' => 'CONSULT',
            'location' => $this->location->ulid,
            'provider' => $this->provider->ulid,
            'starts_at' => CarbonImmutable::parse('2027-03-02 09:00', 'America/Denver')->toIso8601String(),
            'visit_mode' => 'telehealth',
            'first_name' => 'Jordan',
            'last_name' => 'Lee',
            'date_of_birth' => '1990-04-12',
            'phone' => '(801) 555-0142',
            'email' => 'Jordan@Example.com',
            'state' => 'UT',
            'sms_consent' => true,
            ...$overrides,
        ];
    }

    /** Texts the page would send (the booking code, then the patient's texts). */
    private \ArrayObject $texts;

    /** As the page does: a code texted to the number, typed back. */
    private function confirmNumber(string $phone = '(801) 555-0142'): void
    {
        $this->postJson($this->url('/code'), ['phone' => $phone])->assertOk();
        preg_match('/code to book is (\d{6})/', collect($this->texts)->last()['body'], $code);
        $this->postJson($this->url('/code/check'), ['phone' => $phone, 'code' => $code[1]])->assertOk()->assertJsonPath('confirmed', true);
    }

    /** Book as the page does: the number confirmed first. */
    private function book(array $overrides = []): TestResponse
    {
        $this->confirmNumber($overrides['phone'] ?? '(801) 555-0142');

        return $this->post($this->url(), $this->booking($overrides));
    }

    public function test_the_page_offers_only_the_visits_open_online(): void
    {
        $this->get($this->url())
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('booking/Show')
                ->where('clinic.name', 'The Calm Mind Group')
                ->has('types', 1)
                ->where('types.0.value', 'CONSULT'));
    }

    public function test_an_unknown_or_suspended_clinic_has_no_page(): void
    {
        $this->get('/book/01JUNKNOWNCLINIC0000000000')->assertNotFound();

        $this->clinic->update(['is_active' => false]);
        $this->get($this->url())->assertNotFound();
    }

    public function test_only_the_hours_open_online_are_offered(): void
    {
        $this->postJson($this->url('/slots'), ['type' => 'CONSULT', 'location' => $this->location->ulid, 'date' => '2027-03-02'])
            ->assertOk()
            ->assertJsonCount(4) // 9:00 … 9:45, not the staff-only hours after 10
            ->assertJsonPath('0.provider_name', 'Dana Hart, LMFT');

        $this->postJson($this->url('/slots'), ['type' => 'THERAPY', 'location' => $this->location->ulid, 'date' => '2027-03-02'])
            ->assertJsonValidationErrors('type');
    }

    public function test_a_new_patient_books_and_sees_the_confirmation(): void
    {
        $this->book()->assertRedirect($this->url('/booked'));

        $patient = Patient::sole();
        $this->assertSame('MRN-000001', $patient->mrn);
        $this->assertSame('+18015550142', $patient->phones->first()->number);
        $this->assertSame('jordan@example.com', $patient->emails->first()->email);
        $this->assertSame('UT', $patient->addresses->first()->state);
        $this->assertTrue($patient->consents()->where('consent_type', ConsentType::Sms)->where('is_granted', true)->exists());

        $visit = Appointment::sole();
        $this->assertSame(Actor::PatientLink, $visit->booked_by_type);
        $this->assertSame(AppointmentStatus::Confirmed, $visit->status);

        $this->get($this->url('/booked'))->assertInertia(fn (Assert $page) => $page
            ->component('booking/Booked')
            ->where('booking.when', 'Tuesday, March 2 at 9:00 AM')
            ->where('booking.with', 'Dana Hart, LMFT'));
        $this->get($this->url('/booked'))->assertRedirect($this->url()); // shown once
    }

    public function test_a_new_patient_may_say_how_they_found_the_clinic(): void
    {
        (new InstallDefaultConstants)->handle($this->clinic);

        $this->book(['referral_source' => 'made_up'])->assertSessionHasErrors('referral_source');
        $this->book(['referral_source' => 'psychology_today'])->assertSessionHasNoErrors();

        $this->assertSame('psychology_today', Patient::sole()->referral_source);
    }

    public function test_the_same_person_booking_again_keeps_one_chart(): void
    {
        $this->book();
        $this->book([
            'first_name' => 'jordan', 'phone' => '801-555-0142',
            'starts_at' => CarbonImmutable::parse('2027-03-03 09:00', 'America/Denver')->toIso8601String(),
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, Patient::count());
        $this->assertSame(2, Appointment::count());
    }

    public function test_a_visit_staff_approve_waits_as_a_request(): void
    {
        $this->consult->update(['approval_policy' => ApprovalPolicy::Always]);

        $this->book();

        $this->assertSame(AppointmentStatus::Requested, Appointment::sole()->status);
        $this->assertTrue(Task::sole()->due_at->isFuture());   // the request waits in the inbox until an answer is due
        $this->assertSame(TaskType::BookingApproval, Task::sole()->task_type);
    }

    public function test_nothing_is_booked_until_the_number_is_confirmed_with_a_code(): void
    {
        $this->post($this->url(), $this->booking())->assertSessionHasErrors(['phone' => 'Confirm your number with the code we text you.']);
        $this->assertSame(0, Patient::count());   // no chart either

        $this->postJson($this->url('/code'), ['phone' => '(801) 555-0142'])->assertOk()->assertJsonPath('sent_to', 'ending in 0142');
        $this->assertSame('+18015550142', $this->texts[0]['to']);
        $this->postJson($this->url('/code/check'), ['phone' => '(801) 555-0142', 'code' => '000000'])->assertStatus(422);
        $this->post($this->url(), $this->booking())->assertSessionHasErrors('phone');

        $this->confirmNumber();
        $this->post($this->url(), $this->booking())->assertSessionHasNoErrors();
        $this->post($this->url(), $this->booking(['phone' => '(801) 555-0199']))->assertSessionHasErrors('phone');   // a confirmed number proves only itself
    }

    public function test_a_returning_patient_booking_from_the_phone_on_their_chart_is_booked_at_once(): void
    {
        $this->consult->update(['approval_policy' => ApprovalPolicy::NewPatients]);
        $this->book();   // Jordan's first consultation, as a new patient
        $first = Appointment::sole();
        $this->assertSame(AppointmentStatus::Requested, $first->status);
        $first->update(['status' => AppointmentStatus::Completed, 'completed_at' => now(), 'starts_at' => now()->subDays(20), 'ends_at' => now()->subDays(20)->addMinutes(15)]);

        $this->book(['starts_at' => CarbonImmutable::parse('2027-03-03 09:00', 'America/Denver')->toIso8601String()])->assertSessionHasNoErrors();

        $second = Appointment::latest('id')->first();
        $this->assertSame(AppointmentStatus::Confirmed, $second->status);
        $this->assertSame(AutoApprovalReason::ReturningPatient, $second->auto_approved_because);
        $this->assertSame('Booked online from the phone on their chart (confirmed with a code)', collect($second->approval_checks)->firstWhere('key', 'confirmed_caller')['label']);
    }

    public function test_a_person_can_only_have_a_few_requests_waiting_and_a_shared_number_a_familys_worth(): void
    {
        $this->consult->update(['approval_policy' => ApprovalPolicy::Always]);
        $this->setOrganizationSettings($this->clinic, ['online_request_limit' => 1]);
        $at = fn (string $time, string $day = '2027-03-02') => CarbonImmutable::parse("{$day} {$time}", 'America/Denver')->toIso8601String();
        $this->confirmNumber();
        $proof = session(BookOnlineRequest::SESSION_KEY);   // one browser: the number stays confirmed for a while
        $book = function (array $overrides) use ($proof) {
            $this->travel(1)->minutes();   // under the page's per-minute limit

            return $this->withSession([BookOnlineRequest::SESSION_KEY => $proof])->post($this->url(), $this->booking($overrides));
        };

        $book([])->assertSessionHasNoErrors();
        $book(['starts_at' => $at('09:15')])
            ->assertSessionHasErrors(['phone' => "You already have 1 request waiting for the clinic. We'll text you once they're answered, or call us."]);

        // their family books from the same phone, up to the per-person limit times PEOPLE_PER_NUMBER
        foreach (['Sam' => '09:15', 'Alex' => '09:30', 'Riley' => '09:45'] as $name => $time) {
            $book(['first_name' => $name, 'starts_at' => $at($time)])->assertSessionHasNoErrors();
        }
        $book(['first_name' => 'Casey', 'starts_at' => $at('09:00', '2027-03-03')])
            ->assertSessionHasErrors(['phone' => "This number already has 4 requests waiting for the clinic. We'll text you once they're answered, or call us."]);
        $this->assertSame(1 * BookOnlineRequest::PEOPLE_PER_NUMBER, Appointment::count());
    }

    public function test_codes_go_only_to_personal_numbers_and_a_clinic_sends_a_bounded_number(): void
    {
        $this->postJson($this->url('/code'), ['phone' => '(800) 555-0142'])->assertStatus(422)->assertJsonPath('errors.code.0', "That number can't get texts. Enter a US mobile number.");
        $this->postJson($this->url('/code'), ['phone' => '(900) 555-0142'])->assertStatus(422);
        $this->assertCount(0, $this->texts);   // nothing was sent

        // a script cycling numbers: the page stops at the clinic's limit and asks people to call
        app(TenantContext::class)->enter($this->clinic->id);
        foreach (range(1, SendBookingCode::CLINIC_CODES_PER_HOUR) as $n) {
            VerificationCode::create(['phone_hash' => hash('sha256', "number-{$n}"), 'code_hash' => str_repeat('0', 64), 'expires_at' => now()->addMinutes(10)]);
        }
        app(TenantContext::class)->organizationId = null;
        $this->postJson($this->url('/code'), ['phone' => '(801) 555-0142'])->assertStatus(422)->assertJsonPath('errors.code.0', "We can't text a code right now. Please call The Calm Mind Group to book.");
        $this->assertCount(0, $this->texts);
    }

    public function test_bots_and_staff_only_hours_are_turned_away(): void
    {
        $this->book(['website' => 'http://spam.test'])->assertSessionHasErrors('website');
        $this->book(['starts_at' => CarbonImmutable::parse('2027-03-02 10:30', 'America/Denver')->toIso8601String()])
            ->assertSessionHasErrors('starts_at');
        $this->book(['state' => null])->assertSessionHasErrors('state'); // video visits need it

        $this->assertSame(0, Appointment::count());
        $this->assertSame(0, Patient::count()); // a failed booking leaves no chart behind
    }

    public function test_a_parent_books_for_their_child_and_their_number_is_kept_as_the_guardians(): void
    {
        $child = ['first_name' => 'Maya', 'last_name' => 'Lopez', 'date_of_birth' => '2012-06-01', 'email' => 'ana@example.com'];
        $this->confirmNumber();   // Ana's number
        $proof = session(BookOnlineRequest::SESSION_KEY);
        $book = function (array $overrides) use ($proof) {
            $this->travel(1)->minutes();   // under the page's per-minute limit

            return $this->withSession([BookOnlineRequest::SESSION_KEY => $proof])->post($this->url(), $this->booking($overrides));
        };

        $book($child)->assertSessionHasErrors(['guardian_name' => 'Add your name: a parent or guardian books for someone under 18.', 'guardian_relationship']);
        $book([...$child, 'guardian_name' => 'Ana  Lopez', 'guardian_relationship' => 'friend'])->assertSessionHasErrors('guardian_relationship');

        $book([...$child, 'guardian_name' => 'Ana  Lopez', 'guardian_relationship' => 'parent'])->assertSessionHasNoErrors();

        app(TenantContext::class)->enter($this->clinic->id);
        $maya = Patient::sole();
        $this->assertSame([0, 0], [$maya->phones()->count(), $maya->emails()->count()]);   // Ana's number and address, not Maya's
        $guardian = $maya->guardians()->sole();
        $this->assertSame(['Ana Lopez', 'parent', '+18015550142', 'ana@example.com'], [$guardian->full_name, $guardian->relationship, $guardian->phone, $guardian->email]);
        $this->assertTrue($guardian->takesTexts());
        $this->assertSame(0, $maya->consents()->where('consent_type', ConsentType::Sms)->count());   // the yes to texts is Ana's

        // her next visit, booked from the same number, finds Maya's chart
        $book([...$child, 'guardian_name' => 'Ana Lopez', 'guardian_relationship' => 'parent', 'starts_at' => CarbonImmutable::parse('2027-03-03 09:00', 'America/Denver')->toIso8601String()])->assertSessionHasNoErrors();
        $this->assertSame(1, Patient::count());
        $this->assertSame(1, $maya->guardians()->count());
    }
}
