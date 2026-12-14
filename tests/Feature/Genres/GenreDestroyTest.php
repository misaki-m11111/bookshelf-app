<?php

namespace Tests\Feature\Genres;

use App\Models\Book;
use App\Models\Genre;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PDOException;
use Tests\DatabaseTestCase;

class GenreDestroyTest extends DatabaseTestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_the_list_has_a_delete_form_with_confirmation_and_csrf(): void
    {
        $genre = Genre::create(['name' => '削除フォームテスト']);

        $this->actingAs(User::factory()->create())
            ->get(route('genres.index'))
            ->assertOk()
            ->assertSeeInOrder([
                'action="'.route('genres.destroy', $genre).'" method="POST"',
                "onsubmit=\"return confirm('本当に削除しますか？');\"",
                'name="_token"',
                'name="_method" value="DELETE"',
            ], false);
    }

    public function test_an_unlinked_genre_can_be_deleted_without_removing_other_genres(): void
    {
        $genre = Genre::create(['name' => '削除対象テスト']);
        $other = Genre::create(['name' => '削除しないジャンル']);

        $this->actingAs(User::factory()->create())
            ->delete(route('genres.destroy', $genre))
            ->assertRedirect(route('genres.index'))
            ->assertSessionHas('success', 'ジャンルを削除しました。');

        $this->assertModelMissing($genre);
        $this->assertModelExists($other);
        $this->get(route('genres.index'))
            ->assertOk()
            ->assertSeeText('ジャンルを削除しました。')
            ->assertSeeText($other->name)
            ->assertDontSeeText($genre->name);
    }

    public function test_a_genre_with_books_cannot_be_deleted(): void
    {
        $genre = Genre::create(['name' => '書籍付き削除拒否テスト']);
        $book = $this->createBook();
        $book->genres()->attach($genre);

        $this->actingAs(User::factory()->create())
            ->delete(route('genres.destroy', $genre))
            ->assertRedirect(route('genres.index'))
            ->assertSessionHas('error', '書籍が紐づいているジャンルは削除できません。');

        $this->assertModelExists($genre);
        $this->assertModelExists($book);
        $this->assertDatabaseHas('book_genre', ['genre_id' => $genre->id, 'book_id' => $book->id]);
        $this->get(route('genres.index'))
            ->assertOk()
            ->assertSeeText('書籍が紐づいているジャンルは削除できません。')
            ->assertSeeTextInOrder([$genre->name, '1冊']);
    }

    public function test_guests_cannot_delete_a_genre(): void
    {
        $genre = Genre::create(['name' => '未認証削除テスト']);

        $this->delete(route('genres.destroy', $genre))->assertRedirect(route('login'));

        $this->assertModelExists($genre);
    }

    public function test_deleting_a_missing_genre_returns_not_found(): void
    {
        $missingId = (int) Genre::max('id') + 1;

        $this->actingAs(User::factory()->create())
            ->delete(route('genres.destroy', $missingId))
            ->assertNotFound();
    }

    public function test_a_link_added_after_the_check_is_protected_by_the_database(): void
    {
        $genre = Genre::create(['name' => '削除直前の紐付けテスト']);
        $book = $this->createBook();

        Genre::deleting(function (Genre $deletingGenre) use ($book): void {
            $book->genres()->attach($deletingGenre);
        });

        $this->actingAs(User::factory()->create())
            ->delete(route('genres.destroy', $genre))
            ->assertRedirect(route('genres.index'))
            ->assertSessionHas('error', '書籍が紐づいているジャンルは削除できません。');

        $this->assertModelExists($genre);
        $this->assertModelExists($book);
        $this->assertDatabaseHas('book_genre', ['genre_id' => $genre->id, 'book_id' => $book->id]);
    }

    public function test_an_unrelated_foreign_key_error_keeps_the_standard_error_response(): void
    {
        $genre = Genre::create(['name' => '別の外部キー違反テスト']);

        Genre::deleting(function (Genre $deletingGenre): void {
            $exception = new PDOException;
            $exception->errorInfo = ['23000', 1451, 'A foreign key constraint fails: CONSTRAINT `other_genre_id_foreign`'];

            throw new QueryException(DB::connection()->getName(), 'delete from `genres` where `id` = ?', [$deletingGenre->id], $exception);
        });

        $this->actingAs(User::factory()->create())
            ->delete(route('genres.destroy', $genre))
            ->assertInternalServerError()
            ->assertSessionMissing('error');

        $this->assertModelExists($genre);
    }

    private function createBook(): Book
    {
        return User::factory()->create()->books()->create([
            'title' => 'ジャンル削除テスト書籍',
            'author' => '削除テスト著者',
            'isbn' => '9950000000001',
            'published_date' => '2025-01-01',
        ]);
    }
}
