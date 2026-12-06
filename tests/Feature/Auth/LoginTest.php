<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

class LoginTest extends DatabaseTestCase
{
    use DatabaseTransactions;

    public function test_guests_can_move_between_login_and_registration(): void
    {
        $this->withoutVite();

        $this->get('/login')
            ->assertOk()
            ->assertViewIs('auth.login')
            ->assertSee(route('login.store'))
            ->assertSee(route('register'));

        $this->get('/register')->assertOk()->assertSee(route('login'));
    }

    public function test_login_normalizes_email_and_redirects_to_the_home_page(): void
    {
        $user = User::factory()->create(['email' => 'login@example.test']);

        $this->post('/login', [
            'email' => '  LOGIN@example.test  ',
            'password' => 'password',
        ])->assertRedirect('/')->assertSessionHas('success', 'ログインしました。');

        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_authenticated_users_are_redirected_from_the_login_routes(): void
    {
        $this->actingAs(User::factory()->create(), 'web')->get('/login')->assertRedirect('/');
        $this->post('/login')->assertRedirect('/');
    }

    public function test_invalid_credentials_show_the_same_error_and_only_keep_email(): void
    {
        $user = User::factory()->create();

        foreach ([$user->email, 'unknown-login@example.test'] as $email) {
            $this->from('/login')->post('/login', [
                'email' => $email,
                'password' => 'incorrect',
            ])->assertRedirect('/login')
                ->assertSessionHasErrors(['email' => 'メールアドレスまたはパスワードが正しくありません。'])
                ->assertSessionHasInput('email', $email)
                ->assertSessionMissing('_old_input.password');

            $this->assertGuest('web');
        }
    }

    #[DataProvider('invalidInputs')]
    public function test_invalid_input_has_japanese_errors(array $input, array $errors): void
    {
        $this->from('/login')->post('/login', $input)
            ->assertRedirect('/login')
            ->assertSessionHasErrors($errors);

        $this->assertGuest('web');
    }

    public static function invalidInputs(): array
    {
        return [
            'required' => [[], [
                'email' => 'メールアドレスを入力してください。',
                'password' => 'パスワードを入力してください。',
            ]],
            'types' => [['email' => ['invalid'], 'password' => ['invalid']], [
                'email' => 'メールアドレスは文字列で入力してください。',
                'password' => 'パスワードは文字列で入力してください。',
            ]],
            'email length' => [['email' => str_repeat('a', 256), 'password' => 'password'], [
                'email' => 'メールアドレスは255文字以内で入力してください。',
            ]],
            'email format' => [['email' => 'invalid', 'password' => 'password'], [
                'email' => 'メールアドレスの形式で入力してください。',
            ]],
        ];
    }

    public function test_normalized_email_variants_share_the_standard_failed_attempt_limit(): void
    {
        $user = User::factory()->create(['email' => 'limited@example.test']);

        foreach (range(1, 5) as $attempt) {
            $this->from('/login')->post('/login', [
                'email' => $attempt % 2 === 0 ? '  LIMITED@example.test  ' : $user->email,
                'password' => 'incorrect',
            ])->assertSessionHasErrors(['email' => __('auth.failed')]);
        }

        $this->postJson('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertStatus(429)->assertJsonValidationErrors('email');

        $this->assertGuest('web');
    }

    public function test_login_returns_to_the_protected_get_url_with_its_query_string(): void
    {
        Route::middleware(['web', 'auth:web'])->get('/login-test/read', fn () => 'protected');
        $user = User::factory()->create();
        $url = '/login-test/read?page=2';

        $this->get($url)->assertRedirect('/login');

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect($url);

        $this->assertAuthenticatedAs($user, 'web');
    }

    #[DataProvider('changeMethods')]
    public function test_login_does_not_replay_a_protected_change(string $method): void
    {
        $user = User::factory()->create(['name' => '変更前']);
        Route::middleware('web')->get('/login-test/form', fn () => 'form');
        Route::middleware(['web', 'auth:web'])->match([$method], '/login-test/update', function () use ($user) {
            $user->update(['name' => '変更後']);

            return response()->noContent();
        });

        $this->from('/login-test/form')->call($method, '/login-test/update')->assertRedirect('/login');

        $response = $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $response->assertRedirect();
        $this->followRedirects($response)->assertOk();

        $this->assertAuthenticatedAs($user, 'web');
        $this->assertSame('変更前', $user->fresh()->name);
    }

    public static function changeMethods(): array
    {
        return [['POST'], ['PUT'], ['DELETE']];
    }
}
