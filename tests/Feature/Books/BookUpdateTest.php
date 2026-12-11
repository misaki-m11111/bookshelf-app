<?php

namespace Tests\Feature\Books;

use App\Models\Book;
use App\Models\Genre;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

class BookUpdateTest extends DatabaseTestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_only_the_owner_sees_the_edit_link(): void
    {
        $owner = User::factory()->create();
        $book = $this->createBook($owner);
        $editLink = 'href="'.route('books.edit', $book).'"';

        $this->get(route('books.show', $book))->assertOk()->assertDontSee($editLink, false);
        $this->actingAs(User::factory()->create())->get(route('books.show', $book))
            ->assertOk()->assertDontSee($editLink, false);
        $this->actingAs($owner)->get(route('books.show', $book))
            ->assertOk()->assertSee($editLink, false);
    }

    public function test_the_owner_sees_existing_fields_and_selected_genres(): void
    {
        $owner = User::factory()->create();
        $book = $this->createBook($owner);
        $selected = Genre::create(['name' => '選択済みジャンル']);
        $unselected = Genre::create(['name' => '未選択ジャンル']);
        $book->genres()->attach($selected);

        $response = $this->actingAs($owner)->get(route('books.edit', $book))
            ->assertOk()
            ->assertViewIs('books.edit')
            ->assertSee('action="'.route('books.update', $book).'"', false)
            ->assertSee('name="_method" value="PUT"', false)
            ->assertSee('value="'.$book->title.'"', false)
            ->assertSee('value="'.$book->author.'"', false)
            ->assertSee('value="'.$book->isbn.'"', false)
            ->assertSee('value="2025-06-09"', false)
            ->assertSeeText($book->description)
            ->assertSee('value="'.$book->image_url.'"', false)
            ->assertSeeTextInOrder([$selected->name, $unselected->name])
            ->assertSee('href="'.route('books.show', $book).'"', false);

        $this->assertGenreSelection($response->getContent(), $selected, true);
        $this->assertGenreSelection($response->getContent(), $unselected, false);
    }

    public function test_guests_must_log_in_to_edit_or_update_and_can_resume_the_edit_get(): void
    {
        $owner = User::factory()->create();
        $book = $this->createBook($owner);
        $genre = Genre::create(['name' => '認証テストジャンル']);

        $this->put(route('books.update', $book), $this->input($book, [$genre->id]))
            ->assertRedirect(route('login'));
        $this->get(route('books.edit', $book))->assertRedirect(route('login'));
        $this->post(route('login.store'), ['email' => $owner->email, 'password' => 'password'])
            ->assertRedirect(route('books.edit', $book));

        $this->assertSame($book->title, $book->fresh()->title);
        $this->assertDatabaseMissing('book_genre', ['book_id' => $book->id]);
    }

    public function test_non_owners_get_403_even_with_invalid_input_and_missing_books_get_404(): void
    {
        $book = $this->createBook(User::factory()->create());
        $missingId = (int) Book::query()->max('id') + 1;

        $this->actingAs(User::factory()->create())->get(route('books.edit', $book))->assertForbidden();
        $this->put(route('books.update', $book), ['title' => ''])->assertForbidden()->assertSessionHasNoErrors();
        $this->get(route('books.edit', $missingId))->assertNotFound();
        $this->put(route('books.update', $missingId))->assertNotFound();

        $this->assertSame($book->title, $book->fresh()->title);
        $this->assertDatabaseMissing('book_genre', ['book_id' => $book->id]);
    }

    public function test_the_owner_can_keep_the_isbn_and_replace_genres_without_changing_ownership(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $book = $this->createBook($owner);
        $kept = Genre::create(['name' => '維持するジャンル']);
        $removed = Genre::create(['name' => '外すジャンル']);
        $added = Genre::create(['name' => '追加するジャンル']);
        $book->genres()->attach([$kept->id, $removed->id]);
        $input = $this->input($book, [(string) $kept->id, (string) $added->id]) + ['user_id' => $otherUser->id];

        $this->actingAs($owner)->post(route('books.update', $book), $input + ['_method' => 'PUT'])
            ->assertRedirect(route('books.show', $book))
            ->assertSessionHas('success', '書籍を更新しました。');

        $this->assertDatabaseHas('books', [
            'id' => $book->id,
            'user_id' => $owner->id,
            'title' => $input['title'],
            'author' => $input['author'],
            'isbn' => $book->isbn,
            'published_date' => $input['published_date'],
            'description' => null,
            'image_url' => null,
        ]);
        $this->assertEqualsCanonicalizing([$kept->id, $added->id], $book->genres()->get()->modelKeys());
        $this->get(route('books.show', $book))->assertOk()->assertSeeText('書籍を更新しました。');
    }

    public function test_another_books_isbn_is_rejected_and_entered_values_are_preserved(): void
    {
        $owner = User::factory()->create();
        $book = $this->createBook($owner);
        $otherBook = $this->createBook($owner, '0023456789013');
        $original = Genre::create(['name' => '保存済みジャンル']);
        $selected = Genre::create(['name' => '今回の選択']);
        $book->genres()->attach($original);
        $input = array_replace($this->input($book, [(string) $selected->id]), ['isbn' => $otherBook->isbn]);

        $this->actingAs($owner)->put(route('books.update', $book), $input)
            ->assertRedirect(route('books.edit', $book))
            ->assertSessionHasErrors(['isbn' => 'このISBNは既に登録されています。'])
            ->assertSessionHasInput('genres', $input['genres']);

        $response = $this->get(route('books.edit', $book))->assertOk()
            ->assertSeeText('このISBNは既に登録されています。')
            ->assertSee('value="'.$input['title'].'"', false)
            ->assertSee('value="'.$input['published_date'].'"', false);

        $this->assertGenreSelection($response->getContent(), $selected, true);
        $this->assertGenreSelection($response->getContent(), $original, false);
        $this->assertSame($book->isbn, $book->fresh()->isbn);
        $this->assertSame([$original->id], $book->genres()->get()->modelKeys());
    }

    public function test_unchecking_all_genres_preserves_the_empty_selection_after_validation(): void
    {
        $owner = User::factory()->create();
        $book = $this->createBook($owner);
        $genre = Genre::create(['name' => '全解除テストジャンル']);
        $book->genres()->attach($genre);
        $input = array_diff_key($this->input($book, []), ['genres' => true]);

        $this->actingAs($owner)->put(route('books.update', $book), $input)
            ->assertRedirect(route('books.edit', $book))
            ->assertSessionHasErrors(['genres' => 'ジャンルを1つ以上選択してください。']);

        $response = $this->get(route('books.edit', $book))->assertOk()
            ->assertSeeText('ジャンルを1つ以上選択してください。')
            ->assertSee('value="'.$input['title'].'"', false);

        $this->assertGenreSelection($response->getContent(), $genre, false);
        $this->assertSame([$genre->id], $book->genres()->get()->modelKeys());
    }

    public function test_invalid_values_return_japanese_errors_without_updating_the_book(): void
    {
        $owner = User::factory()->create();
        $book = $this->createBook($owner);
        $input = array_replace($this->input($book, [0]), [
            'title' => ['invalid'],
            'author' => str_repeat('著', 256),
            'isbn' => '001-2345678901',
            'published_date' => '2025-02-29',
            'description' => str_repeat('説', 10001),
            'image_url' => 'ftp://example.test/book.jpg',
        ]);

        $this->actingAs($owner)->put(route('books.update', $book), $input)
            ->assertRedirect(route('books.edit', $book))
            ->assertSessionHasErrors([
                'title' => 'タイトルは文字列で入力してください。',
                'author' => '著者名は255文字以内で入力してください。',
                'isbn' => 'ISBNはハイフンなしの半角数字13桁で入力してください。',
                'published_date' => '出版日はYYYY-MM-DD形式の有効な日付を入力してください。',
                'description' => '説明は10,000文字以内で入力してください。',
                'image_url' => '画像URLはHTTPまたはHTTPSの有効なURLを入力してください。',
                'genres.0' => '存在するジャンルを選択してください。',
            ]);

        $this->get(route('books.edit', $book))->assertOk()->assertSeeText('タイトルは文字列で入力してください。');
        $this->assertSame($book->title, $book->fresh()->title);
    }

    public function test_an_isbn_collision_during_update_returns_to_the_edit_form(): void
    {
        $owner = User::factory()->create();
        $book = $this->createBook($owner);
        $otherBook = $this->createBook($owner, '0023456789013');
        $genre = Genre::create(['name' => '更新競合テストジャンル']);
        $input = array_replace($this->input($book, [(string) $genre->id]), ['isbn' => '0034567890123']);

        Book::updating(function (Book $updatingBook) use ($otherBook): void {
            DB::table('books')->where('id', $otherBook->id)->update(['isbn' => $updatingBook->isbn]);
        });

        $this->actingAs($owner)->put(route('books.update', $book), $input)
            ->assertRedirect(route('books.edit', $book))
            ->assertSessionHasErrors(['isbn' => 'このISBNは既に登録されています。'])
            ->assertSessionHasInput('isbn', $input['isbn'])
            ->assertSessionHasInput('genres', $input['genres']);

        $this->assertSame($book->isbn, $book->fresh()->isbn);
        $this->assertSame($otherBook->isbn, $otherBook->fresh()->isbn);
    }

    public function test_a_genre_link_failure_rolls_back_the_update_and_restores_previous_links(): void
    {
        $owner = User::factory()->create();
        $book = $this->createBook($owner);
        $original = Genre::create(['name' => '元のジャンル']);
        $new = Genre::create(['name' => '更新失敗テストジャンル']);
        $book->genres()->attach($original);

        Book::updated(function () use ($new): void {
            $new->delete();
        });

        $this->actingAs($owner)->put(route('books.update', $book), $this->input($book, [$new->id]))
            ->assertInternalServerError()
            ->assertSessionHasNoErrors()
            ->assertSessionMissing('success');

        $this->assertSame($book->title, $book->fresh()->title);
        $this->assertSame([$original->id], $book->genres()->get()->modelKeys());
        $this->assertDatabaseHas('genres', ['id' => $new->id]);
    }

    #[DataProvider('genreIdInputs')]
    public function test_genre_id_types_are_validated(array $genreIds, ?string $message): void
    {
        $owner = User::factory()->create();
        $genre = new Genre(['name' => 'ジャンルID型検証']);
        $genre->id = 1;
        $genre->save();

        $book = $this->createBook($owner);
        $originalGenre = Genre::create(['name' => '型検証前のジャンル']);
        $book->genres()->attach($originalGenre);
        $originalAttributes = $book->fresh()->getAttributes();
        $input = $this->input($book, $genreIds);
        $response = $this->actingAs($owner)->json(
            'PUT', route('books.update', $book), $input, [], JSON_PRESERVE_ZERO_FRACTION
        );

        if ($message === null) {
            $response->assertRedirect(route('books.show', $book));
            $this->assertSame($input['title'], $book->fresh()->title);
            $this->assertSame([$genre->id], $book->genres()->get()->modelKeys());

            return;
        }

        $response->assertUnprocessable()->assertJsonValidationErrors('genres.0');
        $this->assertSame($originalAttributes, $book->fresh()->getAttributes());
        $this->assertSame([$originalGenre->id], $book->genres()->get()->modelKeys());
    }

    public static function genreIdInputs(): array
    {
        $integerError = 'ジャンルIDは整数で指定してください。';

        return [
            'integer id' => [[1], null],
            'string id' => [['1'], null],
            'boolean' => [[true], $integerError],
            'float' => [[1.0], $integerError],
            'array' => [[[1]], $integerError],
            'missing id' => [[0], '存在するジャンルを選択してください。'],
            'duplicate id' => [[1, '1'], '同じジャンルを重複して選択できません。'],
        ];
    }

    private function createBook(User $owner, string $isbn = '0012345678902'): Book
    {
        return $owner->books()->create([
            'title' => '編集前の書籍',
            'author' => '編集前の著者',
            'isbn' => $isbn,
            'published_date' => '2025-06-09',
            'description' => '編集前の説明',
            'image_url' => 'https://example.test/old.jpg',
        ]);
    }

    private function input(Book $book, array $genreIds): array
    {
        return [
            'title' => '更新後の書籍',
            'author' => '更新後の著者',
            'isbn' => $book->isbn,
            'published_date' => '2025-07-10',
            'description' => '',
            'image_url' => '',
            'genres' => $genreIds,
        ];
    }

    private function assertGenreSelection(string $html, Genre $genre, bool $checked): void
    {
        $checkbox = strstr($html, 'name="genres[]" value="'.$genre->id.'"');
        $this->assertNotFalse($checkbox);

        $attributes = explode('>', $checkbox, 2)[0];
        $this->assertSame($checked, str_contains($attributes, ' checked'));
    }
}
