<?php

namespace Tests\Feature;

use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Clients open what is theirs on a host of its own: never where the staff app keeps its sign-in. */
class ClientHostTest extends TestCase
{
    use RefreshDatabase;

    private const APP = 'http://localhost';

    private const CLIENT = 'http://my.localhost';

    /** @var array<string, string|false> what the environment had before, put back afterwards */
    private array $before = [];

    protected function setUp(): void
    {
        $this->before = ['APP_URL' => getenv('APP_URL'), 'CLIENT_URL' => getenv('CLIENT_URL')];
        $this->setEnv('APP_URL', self::APP);   // read as the app boots, like the server's .env
        $this->setEnv('CLIENT_URL', self::CLIENT);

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
}
