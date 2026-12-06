<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

class RegistrationTest extends DatabaseTestCase
{
    use DatabaseTransactions;

    public function test_a_guest_can_open_the_registration_form(): void
    {
        $this->withoutVite();

        $this->get('/register')
            ->assertOk()
            ->assertViewIs('auth.register')
            ->assertSee(route('register.store'));
    }

    public function test_registration_creates_a_user_and_logs_them_in(): void
    {
        $this->withSession(['url.intended' => '/previous'])
            ->post('/register', $this->registrationInput([
                'email' => '  REGISTRATION@example.test  ',
                'email_verified_at' => '2026-12-04 00:00:00',
            ]))
            ->assertRedirect('/')
            ->assertSessionHas('success', '会員登録が完了しました。')
            ->assertSessionMissing('url.intended');

        $user = User::where('email', 'registration@example.test')->sole();
        $this->assertSame('登録テスト', $user->name);
        $this->assertSame('registration@example.test', $user->email);
        $this->assertNull($user->email_verified_at);
        $this->assertNotSame('aaaaaaaa', $user->password);
        $this->assertTrue(Hash::check('aaaaaaaa', $user->password));
        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_authenticated_users_are_redirected_from_the_registration_routes(): void
    {
        $user = User::factory()->create();
        $count = User::count();

        $this->actingAs($user, 'web')->get('/register')->assertRedirect('/');
        $this->post('/register', $this->registrationInput())->assertRedirect('/');

        $this->assertDatabaseCount('users', $count);
    }

    public function test_normalized_duplicate_email_is_rejected_and_only_non_secret_fields_are_retained(): void
    {
        User::factory()->create(['email' => 'registration@example.test']);
        $count = User::count();

        $this->from('/register')->post('/register', $this->registrationInput([
            'email' => '  REGISTRATION@example.test  ',
        ]))
            ->assertRedirect('/register')
            ->assertSessionHasErrors(['email' => 'このメールアドレスはすでに登録されています。'])
            ->assertSessionHasInput('name', '登録テスト')
            ->assertSessionHasInput('email')
            ->assertSessionMissing('_old_input.password')
            ->assertSessionMissing('_old_input.password_confirmation');

        $this->assertGuest('web');
        $this->assertDatabaseCount('users', $count);
    }

    public function test_required_fields_show_japanese_errors(): void
    {
        $this->from('/register')->post('/register')
            ->assertRedirect('/register')
            ->assertSessionHasErrors([
                'name' => 'お名前を入力してください。',
                'email' => 'メールアドレスを入力してください。',
                'password' => 'パスワードを入力してください。',
                'password_confirmation' => '確認用パスワードを入力してください。',
            ]);
    }

    #[DataProvider('invalidFields')]
    public function test_invalid_fields_are_rejected(array $overrides, string $field, string $message): void
    {
        $count = User::count();

        $this->from('/register')->post('/register', $this->registrationInput($overrides))
            ->assertRedirect('/register')
            ->assertSessionHasErrors([$field => $message]);

        $this->assertGuest('web');
        $this->assertDatabaseCount('users', $count);
    }

    public static function invalidFields(): array
    {
        $longPassword = str_repeat('あ', 24).'a';

        return [
            'name type' => [['name' => ['入力']], 'name', 'お名前は文字列で入力してください。'],
            'name length' => [['name' => str_repeat('あ', 256)], 'name', 'お名前は255文字以内で入力してください。'],
            'email type' => [['email' => ['入力']], 'email', 'メールアドレスは文字列で入力してください。'],
            'email length before format' => [['email' => str_repeat('a', 256)], 'email', 'メールアドレスは255文字以内で入力してください。'],
            'email format' => [['email' => 'not-an-email'], 'email', 'メールアドレスの形式で入力してください。'],
            'password type' => [['password' => ['入力']], 'password', 'パスワードは文字列で入力してください。'],
            'password too short' => [['password' => 'aaaaaaa', 'password_confirmation' => 'aaaaaaa'], 'password', 'パスワードは8文字以上で入力してください。'],
            'password exceeds 72 bytes' => [['password' => $longPassword, 'password_confirmation' => $longPassword], 'password', 'パスワードは72バイト以内で入力してください。'],
            'confirmation differs' => [['password_confirmation' => 'bbbbbbbb'], 'password_confirmation', 'パスワードが一致しません。'],
        ];
    }

    public function test_name_at_255_characters_and_password_at_72_bytes_are_accepted(): void
    {
        $password = str_repeat('あ', 24);

        $this->post('/register', $this->registrationInput([
            'name' => str_repeat('あ', 255),
            'password' => $password,
            'password_confirmation' => $password,
        ]))->assertRedirect('/')->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check($password, User::where('email', 'registration@example.test')->sole()->password));
    }

    public function test_a_password_that_looks_like_a_hash_is_still_hashed_as_plaintext(): void
    {
        $password = Hash::make('test input');

        $this->post('/register', $this->registrationInput([
            'password' => $password,
            'password_confirmation' => $password,
        ]))->assertRedirect('/')->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check($password, User::where('email', 'registration@example.test')->sole()->password));
    }

    private function registrationInput(array $overrides = []): array
    {
        return array_replace([
            'name' => '登録テスト',
            'email' => 'registration@example.test',
            'password' => 'aaaaaaaa',
            'password_confirmation' => 'aaaaaaaa',
        ], $overrides);
    }
}
