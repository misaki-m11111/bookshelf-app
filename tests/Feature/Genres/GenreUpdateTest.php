<?php

namespace Tests\Feature\Genres;

use App\Models\Genre;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

class GenreUpdateTest extends DatabaseTestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_signed_in_users_see_the_current_name_and_edit_form(): void
    {
        $genre = Genre::create(['name' => '編集初期値テスト']);

        $this->actingAs(User::factory()->create())
            ->get(route('genres.edit', $genre))
            ->assertOk()
            ->assertViewIs('genres.edit')
            ->assertSee('value="'.$genre->name.'"', false)
            ->assertSee('action="'.route('genres.update', $genre).'"', false)
            ->assertSee('name="_method" value="PUT"', false)
            ->assertSee('href="'.route('genres.index').'"', false)
            ->assertSeeText('キャンセル');
    }

    public function test_guests_cannot_update_and_return_to_the_edit_page_after_login(): void
    {
        $genre = Genre::create(['name' => '編集認証テスト']);
        $user = User::factory()->create();
        $editUrl = route('genres.edit', $genre);

        $this->put(route('genres.update', $genre), ['name' => '未認証で変更'])
            ->assertRedirect(route('login'));
        $this->get($editUrl)->assertRedirect(route('login'));
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect($editUrl);
        $this->get($editUrl)->assertOk();
        $this->assertSame('編集認証テスト', $genre->fresh()->name);
    }

    public function test_missing_genre_returns_not_found_for_edit_and_update(): void
    {
        $missingId = (int) Genre::max('id') + 1;
        $genreCount = Genre::count();
        $this->actingAs(User::factory()->create());

        $this->get(route('genres.edit', $missingId))->assertNotFound();
        $this->put(route('genres.update', $missingId))->assertNotFound();
        $this->assertDatabaseCount('genres', $genreCount);
    }

    public function test_a_user_can_rename_a_genre_without_changing_another_users_book_links(): void
    {
        $genre = Genre::create(['name' => '紐付け維持テスト']);
        $other = Genre::create(['name' => 'もう一つの分類']);
        $owner = User::factory()->create();
        $book = $owner->books()->create([
            'title' => 'ジャンル更新テスト書籍',
            'author' => '更新テスト著者',
            'isbn' => '9960000000001',
            'published_date' => '2025-01-01',
        ]);
        $book->genres()->attach([$genre->id, $other->id]);
        $links = DB::table('book_genre')->where('book_id', $book->id)->orderBy('id')->get();

        $this->actingAs(User::factory()->create())
            ->put(route('genres.update', $genre), ['name' => '　 ＡbＣ更新後 　', 'id' => $other->id])
            ->assertRedirect(route('genres.index'))
            ->assertSessionHas('success', 'ジャンルを更新しました。');

        $this->assertSame('ＡbＣ更新後', $genre->fresh()->name);
        $this->assertSame('もう一つの分類', $other->fresh()->name);
        $this->assertModelExists($book);
        $this->assertEquals($links, DB::table('book_genre')->where('book_id', $book->id)->orderBy('id')->get());

        $this->get(route('genres.index'))
            ->assertOk()
            ->assertSeeText('ジャンルを更新しました。')
            ->assertSeeTextInOrder(['ＡbＣ更新後', '1冊']);
        $this->get(route('books.show', $book))->assertOk()->assertSeeText('ＡbＣ更新後');
    }

    #[DataProvider('validNames')]
    public function test_self_matches_and_a_255_character_name_can_be_saved(string $name): void
    {
        $genre = Genre::create(['name' => 'Case更新テスト']);

        $this->actingAs(User::factory()->create())
            ->put(route('genres.update', $genre), ['name' => $name])
            ->assertRedirect(route('genres.index'))
            ->assertSessionHas('success', 'ジャンルを更新しました。');

        $this->assertSame($name, $genre->fresh()->name);
    }

    public static function validNames(): array
    {
        return [
            'unchanged' => ['Case更新テスト'],
            'case' => ['case更新テスト'],
            'width' => ['Ｃａｓｅ更新テスト'],
            '255 characters' => [str_repeat('あ', 255)],
        ];
    }

    #[DataProvider('invalidNames')]
    public function test_invalid_names_return_to_the_edit_form_without_changing_the_genre(array $input, string $message): void
    {
        $genre = Genre::create(['name' => '変更前の名前']);

        $this->actingAs(User::factory()->create())
            ->put(route('genres.update', $genre), $input)
            ->assertRedirect(route('genres.edit', $genre))
            ->assertSessionHasErrors(['name' => $message]);

        $this->get(route('genres.edit', $genre))->assertOk()->assertSeeText($message);
        $this->assertSame('変更前の名前', $genre->fresh()->name);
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
    public function test_a_name_matching_another_genre_is_rejected_and_preserved(string $input, string $oldName): void
    {
        $genre = Genre::create(['name' => '更新対象']);
        $other = Genre::create(['name' => 'Case重複テスト']);

        $this->actingAs(User::factory()->create())
            ->put(route('genres.update', $genre), ['name' => $input, 'id' => $other->id])
            ->assertRedirect(route('genres.edit', $genre))
            ->assertSessionHasErrors(['name' => 'このジャンル名は既に登録されています。'])
            ->assertSessionHasInput('name', $oldName);

        $this->get(route('genres.edit', $genre))
            ->assertOk()
            ->assertSee('value="'.$oldName.'"', false)
            ->assertSeeText('このジャンル名は既に登録されています。');

        $this->assertSame('更新対象', $genre->fresh()->name);
        $this->assertSame('Case重複テスト', $other->fresh()->name);
    }

    public static function duplicateNames(): array
    {
        return [
            'same' => ['Case重複テスト', 'Case重複テスト'],
            'case' => ['case重複テスト', 'case重複テスト'],
            'width' => ['Ｃａｓｅ重複テスト', 'Ｃａｓｅ重複テスト'],
            'whitespace' => ['　 Case重複テスト 　', 'Case重複テスト'],
        ];
    }

    public function test_a_duplicate_name_at_update_is_reported_as_a_validation_error(): void
    {
        $genre = Genre::create(['name' => '競合前の名前']);
        $other = Genre::create(['name' => '別の更新対象']);
        $name = '同時更新テスト';

        Genre::updating(function () use ($other, $name): void {
            DB::table('genres')->where('id', $other->id)->update(['name' => $name]);
        });

        $this->actingAs(User::factory()->create())
            ->put(route('genres.update', $genre), ['name' => $name])
            ->assertRedirect(route('genres.edit', $genre))
            ->assertSessionHasErrors(['name' => 'このジャンル名は既に登録されています。'])
            ->assertSessionHasInput('name', $name);

        $this->assertSame('競合前の名前', $genre->fresh()->name);
        $this->assertSame($name, $other->fresh()->name);
    }

    public function test_a_different_unique_constraint_is_not_reported_as_a_name_error(): void
    {
        $genre = Genre::create(['name' => '更新前の名前']);
        $other = Genre::create(['name' => '既存の別ID']);

        Genre::updating(function (Genre $updatingGenre) use ($other): void {
            $updatingGenre->id = $other->id;
        });

        $this->actingAs(User::factory()->create())
            ->put(route('genres.update', $genre), ['name' => '別の制約テスト'])
            ->assertInternalServerError();

        $this->assertSame('更新前の名前', $genre->fresh()->name);
        $this->assertSame('既存の別ID', $other->fresh()->name);
    }
}
