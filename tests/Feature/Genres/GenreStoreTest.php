<?php

namespace Tests\Feature\Genres;

use App\Models\Genre;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

class GenreStoreTest extends DatabaseTestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_the_create_url_displays_the_registration_form(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/genres/create')
            ->assertOk()
            ->assertViewIs('genres.create')
            ->assertSee('action="'.route('genres.store').'"', false)
            ->assertSee('href="'.route('genres.index').'"', false)
            ->assertSeeText('キャンセル');
    }

    public function test_guests_cannot_open_or_submit_the_form(): void
    {
        $this->get(route('genres.create'))->assertRedirect(route('login'));
        $this->post(route('genres.store'), ['name' => '未認証登録テスト'])
            ->assertRedirect(route('login'));

        $this->assertDatabaseMissing('genres', ['name' => '未認証登録テスト']);
    }

    public function test_registration_preserves_the_trimmed_spelling_and_shows_success(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('genres.store'), ['name' => '　 ＡbＣ登録テスト 　'])
            ->assertRedirect(route('genres.index'))
            ->assertSessionHas('success', 'ジャンルを登録しました。');

        $this->assertSame('ＡbＣ登録テスト', Genre::where('name', 'ＡbＣ登録テスト')->sole()->name);

        $this->get(route('genres.index'))
            ->assertOk()
            ->assertSeeText('ジャンルを登録しました。')
            ->assertSeeTextInOrder(['ＡbＣ登録テスト', '0冊']);
    }

    public function test_a_name_of_255_characters_can_be_saved(): void
    {
        $name = str_repeat('あ', 255);

        $this->actingAs(User::factory()->create())
            ->post(route('genres.store'), ['name' => $name])
            ->assertRedirect(route('genres.index'));

        $this->assertDatabaseHas('genres', ['name' => $name]);
    }

    #[DataProvider('invalidNames')]
    public function test_invalid_names_return_to_the_form(array $input, string $message): void
    {
        $genreCount = Genre::count();

        $this->actingAs(User::factory()->create())
            ->post(route('genres.store'), $input)
            ->assertRedirect(route('genres.create'))
            ->assertSessionHasErrors(['name' => $message]);

        $this->get(route('genres.create'))->assertOk()->assertSeeText($message);
        $this->assertDatabaseCount('genres', $genreCount);
    }

    public static function invalidNames(): array
    {
        return [
            'missing' => [[], 'ジャンル名を入力してください。'],
            'whitespace' => [['name' => "　 \t　"], 'ジャンル名を入力してください。'],
            'array' => [['name' => ['不正']], 'ジャンル名は文字列で入力してください。'],
            '256 characters' => [['name' => str_repeat('あ', 256)], 'ジャンル名は255文字以内で入力してください。'],
        ];
    }

    #[DataProvider('duplicateNames')]
    public function test_equivalent_names_are_rejected_and_input_is_preserved(string $input, string $oldName): void
    {
        $existing = Genre::create(['name' => 'Case登録テスト']);

        $this->actingAs(User::factory()->create())
            ->post(route('genres.store'), ['name' => $input])
            ->assertRedirect(route('genres.create'))
            ->assertSessionHasErrors(['name' => 'このジャンル名は既に登録されています。'])
            ->assertSessionHasInput('name', $oldName);

        $this->get(route('genres.create'))
            ->assertOk()
            ->assertSee('value="'.$oldName.'"', false)
            ->assertSeeText('このジャンル名は既に登録されています。');

        $this->assertSame([$existing->id], Genre::where('name', $oldName)->pluck('id')->all());
    }

    public static function duplicateNames(): array
    {
        return [
            'same name' => ['Case登録テスト', 'Case登録テスト'],
            'case' => ['case登録テスト', 'case登録テスト'],
            'character width' => ['Ｃａｓｅ登録テスト', 'Ｃａｓｅ登録テスト'],
            'surrounding whitespace' => ['　 Case登録テスト 　', 'Case登録テスト'],
        ];
    }

    public function test_a_duplicate_at_insert_is_reported_as_a_validation_error(): void
    {
        $name = '同時登録テスト';
        $user = User::factory()->create();

        Genre::creating(function (Genre $genre): void {
            DB::table('genres')->insert(['name' => $genre->name]);
        });

        $this->actingAs($user)
            ->post(route('genres.store'), ['name' => $name])
            ->assertRedirect(route('genres.create'))
            ->assertSessionHasErrors(['name' => 'このジャンル名は既に登録されています。'])
            ->assertSessionHasInput('name', $name);

        $this->assertSame(1, Genre::where('name', $name)->count());
    }

    public function test_a_different_unique_constraint_is_not_reported_as_a_name_error(): void
    {
        $existing = Genre::create(['name' => '既存IDテスト']);

        Genre::creating(function (Genre $genre) use ($existing): void {
            $genre->id = $existing->id;
        });

        $this->actingAs(User::factory()->create())
            ->post(route('genres.store'), ['name' => '別の制約テスト'])
            ->assertInternalServerError();

        $this->assertDatabaseMissing('genres', ['name' => '別の制約テスト']);
    }
}
