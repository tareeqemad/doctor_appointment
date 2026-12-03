<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\TestCase;

class ErrorPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('web')->get('/_test/broken', fn () => throw new RuntimeException('boom'));
        Route::middleware('web')->match(['get', 'post'], '/_test/expired', fn () => abort(419));
    }

    public function test_a_missing_page_is_vistoras_own_page_with_a_way_home(): void
    {
        $this->get('/no-such-page')
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page->component('errors/Show')->where('status', 404)->where('forClient', false));
    }

    public function test_a_client_link_that_no_longer_works_says_so_without_a_sign_in(): void
    {
        $this->get('/v/not-a-real-link')
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page->component('errors/Show')->where('forClient', true));
    }

    public function test_a_server_error_gets_the_page_unless_debugging(): void
    {
        config(['app.debug' => false]);
        $this->get('/_test/broken')
            ->assertStatus(500)
            ->assertInertia(fn (Assert $page) => $page->component('errors/Show')->where('status', 500));

        config(['app.debug' => true]);
        $this->get('/_test/broken')->assertStatus(500)->assertSee('RuntimeException');
    }

    public function test_an_expired_page_inside_the_app_goes_back_with_a_message(): void
    {
        $this->from('/dashboard')
            ->post('/_test/expired', [], ['X-Inertia' => 'true'])
            ->assertRedirect('/dashboard')
            ->assertSessionHas('error');

        $this->get('/_test/expired')
            ->assertStatus(419)
            ->assertInertia(fn (Assert $page) => $page->component('errors/Show')->where('status', 419));
    }

    public function test_json_and_the_api_keep_their_own_errors(): void
    {
        $this->getJson('/no-such-page')->assertNotFound()->assertJsonMissingPath('component');
        $this->get('/api/v1/no-such-endpoint')->assertNotFound()->assertJsonPath('error.code', 'not_found');
    }
}
