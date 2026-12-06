<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Tests\DatabaseTestCase;

class LogoutTest extends DatabaseTestCase
{
    use DatabaseTransactions;

    public function test_logout_ends_the_session_and_shows_a_success_message_on_the_login_page(): void
    {
        $this->withoutVite();
        Route::middleware(['web', 'auth:web'])->get('/logout-test/protected', fn () => 'protected');

        $this->actingAs(User::factory()->create(), 'web')
            ->withSession(['logout_test_value' => '前のセッション']);
        $this->get('/logout-test/protected')->assertOk();

        $session = $this->app['session']->driver();
        $previousSessionId = $session->getId();
        $previousToken = $session->token();

        $response = $this->post(route('logout'));

        $response->assertRedirect(route('login'))
            ->assertSessionHas('success', 'ログアウトしました。')
            ->assertSessionMissing('logout_test_value')
            ->assertSessionHas('_token');

        $this->assertGuest('web');
        $this->assertNotSame($previousSessionId, $session->getId());
        $this->assertNotSame($previousToken, $session->token());
        $this->get(route('login'))->assertOk()->assertSeeText('ログアウトしました。');
        $this->get('/logout-test/protected')->assertRedirect(route('login'));
    }

    public function test_a_get_request_cannot_log_out_an_authenticated_user(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'web')->get(route('logout'))->assertStatus(405);

        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_a_guest_cannot_use_the_logout_route(): void
    {
        $this->post(route('logout'))
            ->assertRedirect(route('login'))
            ->assertSessionMissing('success');

        $this->assertGuest('web');
    }
}
