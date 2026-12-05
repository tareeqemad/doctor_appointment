<?php

namespace Tests\Feature;

use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Each host serves its own pages: the website on the bare domain, clients on theirs, never where the staff
 * app keeps its sign-in.
 */
class SeparateHostsTest extends TestCase
{
    use RefreshDatabase;

    private const APP = 'http://localhost';

    private const CLIENT = 'http://my.localhost';

    private const SITE = 'http://site.localhost';

    /** @var array<string, string|false> what the environment had before, put back afterwards */
    private array $before = [];

    protected function setUp(): void
    {
        $this->before = ['APP_URL' => getenv('APP_URL'), 'CLIENT_URL' => getenv('CLIENT_URL'), 'SITE_URL' => getenv('SITE_URL'), 'SITE_DEMO_URL' => getenv('SITE_DEMO_URL')];
        $this->setEnv('APP_URL', self::APP);   // read as the app boots, like the server's .env
        $this->setEnv('CLIENT_URL', self::CLIENT);
        $this->setEnv('SITE_URL', self::SITE);
        $this->setEnv('SITE_DEMO_URL', null);

        parent::setUp();
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        foreach ($this->before as $name => $value) {
            $this->setEnv($name, $value === false ? null : $value);
        }
    }

    private function setEnv(string $name, ?string $value): void
    {
        foreach ([&$_ENV, &$_SERVER] as &$variables) {
            if ($value === null) {
                unset($variables[$name]);
            } else {
                $variables[$name] = $value;
            }
        }
        putenv($value === null ? $name : "{$name}={$value}");
    }

    public function test_links_for_clients_point_at_the_client_host_and_its_pages_open_there(): void
    {
        $clinic = Organization::factory()->create();

        $this->assertSame(self::CLIENT.'/portal/login', route('portal.login'));
        $this->assertSame(self::CLIENT."/book/{$clinic->ulid}", route('booking.show', $clinic->ulid));
        $this->assertSame(self::CLIENT.'/v/abc', route('visit-link.show', 'abc'));

        $this->get(self::CLIENT.'/portal/login')->assertOk();
        $this->get(self::CLIENT.'/')->assertRedirect(self::CLIENT.'/portal');
    }

    public function test_an_older_link_on_the_app_host_moves_to_the_client_host_and_the_staff_app_stays_on_its_own(): void
    {
        $this->get(self::APP.'/portal/login?next=1')->assertStatus(301)->assertRedirect(self::CLIENT.'/portal/login?next=1');
        $this->get(self::APP.'/f/token123')->assertStatus(301)->assertRedirect(self::CLIENT.'/f/token123');
        $this->get(self::CLIENT.'/login')->assertStatus(301)->assertRedirect(self::APP.'/login');

        $this->post(self::APP.'/portal/login', ['email' => 'a@example.com'])->assertNotFound();
        $this->post(self::CLIENT.'/login', ['email' => 'a@example.com'])->assertNotFound();
        $this->get(self::APP.'/login')->assertOk();
    }

    public function test_the_website_shows_on_its_own_host_and_sends_everything_else_to_the_app(): void
    {
        $this->get(self::SITE.'/')->assertOk()
            ->assertSee('Be fully in the room.')
            ->assertSee(self::APP.'/login', false)
            ->assertSee(self::CLIENT.'/portal/login', false)
            ->assertSee('Demos open soon.');   // no demo link set yet

        $this->get(self::SITE.'/login')->assertStatus(301)->assertRedirect(self::APP.'/login');
        $this->get(self::SITE.'/portal/login')->assertStatus(301)->assertRedirect(self::APP.'/portal/login');
        $this->post(self::SITE.'/login', ['email' => 'a@example.com'])->assertNotFound();
        $this->get(self::APP.'/')->assertRedirect();   // the app's own front door is unchanged
    }
}
