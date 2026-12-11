<?php

namespace Tests\Feature\Books;

use App\Models\Book;
use App\Models\Genre;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DatabaseTestCase;

class BookStoreTest extends DatabaseTestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_guests_are_redirected_to_login_and_the_protected_get_resumes_after_login(): void
    {
        $owner = User::factory()->create();
        $genre = Genre::create(['name' => '登録認証テスト']);
        $input = $this->input($genre);

        $this->post(route('books.store'), $input)->assertRedirect(route('login'));
        $this->assertDatabaseMissing('books', ['isbn' => $input['isbn']]);

        $this->get('/books/create')->assertRedirect(route('login'));
        $this->post(route('login.store'), ['email' => $owner->email, 'password' => 'password'])
            ->assertRedirect(route('books.create'));

        $this->get(route('books.create'))->assertOk()->assertViewIs('books.create');
        $this->assertDatabaseMissing('books', ['isbn' => $input['isbn']]);
    }

    public function test_the_create_form_uses_all_genres_in_creation_order_then_id_order(): void
    {
        $later = $this->createGenre('最後のジャンル', '2026-01-02 00:00:00');
        $first = $this->createGenre('最初のジャンル', '2026-01-01 00:00:00');
        $second = $this->createGenre('二番目のジャンル', '2026-01-01 00:00:00');

        $this->actingAs(User::factory()->create())->get('/books/create')
            ->assertOk()
            ->assertViewIs('books.create')
            ->assertSee('action="'.route('books.store').'"', false)
            ->assertSee('href="'.route('books.index').'"', false)
            ->assertSeeText('キャンセル')
            ->assertSeeInOrder([$first->name, $second->name, $later->name])
            ->assertSee('name="genres[]"', false)
            ->assertSee('name="_token"', false);
    }

    public function test_registration_saves_the_signed_in_owner_and_multiple_genres_and_shows_the_notice(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $first = Genre::create(['name' => '登録テスト小説']);
        $second = Genre::create(['name' => '登録テスト歴史']);
        $input = array_replace($this->input($first), [
            'user_id' => $otherUser->id,
            'genres' => [(string) $first->id, (string) $second->id],
        ]);

        $response = $this->actingAs($owner)->post(route('books.store'), $input);
        $book = Book::where('isbn', $input['isbn'])->sole();
        $response->assertRedirect(route('books.show', $book))->assertSessionHas('success', '書籍を登録しました。');
        $this->assertDatabaseHas('books', [
            'id' => $book->id,
            'user_id' => $owner->id,
            'title' => $input['title'],
            'author' => $input['author'],
            'published_date' => $input['published_date'],
            'description' => null,
            'image_url' => null,
        ]);
        $this->assertEqualsCanonicalizing([$first->id, $second->id], $book->genres()->get()->modelKeys());
        $this->get(route('books.show', $book))->assertOk()->assertSeeText('書籍を登録しました。');
    }

    public function test_valid_input_at_the_length_limits_and_a_future_date_can_be_saved(): void
    {
        $owner = User::factory()->create();
        $genre = Genre::create(['name' => '登録上限テスト']);
        $urlPrefix = 'https://example.test/';
        $input = array_replace($this->input($genre), [
            'title' => str_repeat('書', 255),
            'author' => str_repeat('著', 255),
            'description' => str_repeat('説', 10000),
            'image_url' => $urlPrefix.str_repeat('a', 2048 - strlen($urlPrefix)),
            'published_date' => '9999-12-31',
        ]);

        $response = $this->actingAs($owner)->post(route('books.store'), $input);
        $book = Book::where('isbn', $input['isbn'])->sole();
        $response->assertRedirect(route('books.show', $book));
        $this->assertSame($input['description'], $book->description);
        $this->assertSame($input['image_url'], $book->image_url);
        $this->assertSame('9999-12-31', $book->published_date->format('Y-m-d'));
    }

    public function test_required_fields_show_japanese_errors(): void
    {
        $this->actingAs(User::factory()->create())->post(route('books.store'))
            ->assertRedirect(route('books.create'))
            ->assertSessionHasErrors([
                'title' => 'タイトルを入力してください。',
                'author' => '著者名を入力してください。',
                'isbn' => 'ISBNを入力してください。',
                'published_date' => '出版日を入力してください。',
                'genres' => 'ジャンルを1つ以上選択してください。',
            ]);
    }

    #[DataProvider('invalidInputs')]
    public function test_invalid_fields_are_rejected(string $field, mixed $value, string $errorKey, string $message): void
    {
        $genre = Genre::create(['name' => '登録検証テスト']);
        $input = array_replace($this->input($genre), [$field => $value]);

        $this->actingAs(User::factory()->create())->post(route('books.store'), $input)
            ->assertRedirect(route('books.create'))
            ->assertSessionHasErrors([$errorKey => $message]);

        $this->assertDatabaseMissing('books', ['title' => '登録テスト書籍']);
    }

    public static function invalidInputs(): array
    {
        return [
            'title length' => ['title', str_repeat('書', 256), 'title', 'タイトルは255文字以内で入力してください。'],
            'author length' => ['author', str_repeat('著', 256), 'author', '著者名は255文字以内で入力してください。'],
            'ISBN length' => ['isbn', '001234567890', 'isbn', 'ISBNはハイフンなしの半角数字13桁で入力してください。'],
            'ISBN hyphen' => ['isbn', '001-2345678901', 'isbn', 'ISBNはハイフンなしの半角数字13桁で入力してください。'],
            'ISBN full width' => ['isbn', '００１２３４５６７８９０１', 'isbn', 'ISBNはハイフンなしの半角数字13桁で入力してください。'],
            'nonexistent date' => ['published_date', '2025-02-29', 'published_date', '出版日はYYYY-MM-DD形式の有効な日付を入力してください。'],
            'date below range' => ['published_date', '0999-12-31', 'published_date', '出版日は1000-01-01から9999-12-31の範囲で入力してください。'],
            'description length' => ['description', str_repeat('説', 10001), 'description', '説明は10,000文字以内で入力してください。'],
            'URL length' => ['image_url', 'https://example.test/'.str_repeat('a', 2048), 'image_url', '画像URLは2,048文字以内で入力してください。'],
            'URL protocol' => ['image_url', 'ftp://example.test/test.jpg', 'image_url', '画像URLはHTTPまたはHTTPSの有効なURLを入力してください。'],
            'genre integer' => ['genres', ['wrong'], 'genres.0', 'ジャンルIDは整数で指定してください。'],
            'genre missing' => ['genres', [0], 'genres.0', '存在するジャンルを選択してください。'],
        ];
    }

    public function test_duplicate_genres_are_rejected_and_checked_values_are_preserved(): void
    {
        $genre = Genre::create(['name' => '登録選択保持テスト']);
        $input = array_replace($this->input($genre), ['genres' => [$genre->id, (string) $genre->id]]);

        $this->actingAs(User::factory()->create())->post(route('books.store'), $input)
            ->assertRedirect(route('books.create'))
            ->assertSessionHasErrors(['genres.0' => '同じジャンルを重複して選択できません。']);

        $this->get(route('books.create'))->assertOk()
            ->assertSee('value="'.$input['title'].'"', false)
            ->assertSee(' checked', false);
    }

    public function test_invalid_input_types_render_errors_and_no_genre_is_checked(): void
    {
        $genre = Genre::create(['name' => '登録型テスト']);
        $input = array_replace($this->input($genre), ['title' => ['invalid'], 'genres' => (string) $genre->id]);

        $this->actingAs(User::factory()->create())->post(route('books.store'), $input)
            ->assertRedirect(route('books.create'))
            ->assertSessionHasErrors([
                'title' => 'タイトルは文字列で入力してください。',
                'genres' => 'ジャンルは配列で指定してください。',
            ]);

        $this->get(route('books.create'))->assertOk()
            ->assertSeeText('ジャンルは配列で指定してください。')
            ->assertSee('value="'.$input['author'].'"', false)
            ->assertDontSee(' checked', false);
    }

    public function test_the_shared_form_uses_existing_genres_until_an_unchecked_submission(): void
    {
        $owner = User::factory()->create();
        $genre = Genre::create(['name' => '共通フォーム全解除テスト']);
        $input = $this->input($genre);
        $book = $owner->books()->create(array_diff_key($input, ['genres' => true]));
        $book->genres()->attach($genre);
        $data = ['book' => $book, 'genres' => Genre::all()];

        $this->view('books._form', $data + ['errors' => new ViewErrorBag])
            ->assertSee(' checked', false);

        $errors = (new ViewErrorBag)->put('default', new MessageBag([
            'genres' => ['ジャンルを1つ以上選択してください。'],
        ]));

        $this->view('books._form', $data + ['errors' => $errors])
            ->assertSee('ジャンルを1つ以上選択してください。')
            ->assertDontSee(' checked', false);
    }

    public function test_existing_isbn_is_rejected_without_creating_another_book(): void
    {
        $owner = User::factory()->create();
        $genre = Genre::create(['name' => '登録重複テスト']);
        $input = $this->input($genre);
        $owner->books()->create(array_diff_key($input, ['genres' => true]));

        $this->actingAs($owner)->post(route('books.store'), $input)
            ->assertRedirect(route('books.create'))
            ->assertSessionHasErrors(['isbn' => 'このISBNは既に登録されています。']);

        $this->assertSame(1, Book::where('isbn', $input['isbn'])->count());
    }

    public function test_an_isbn_collision_at_insert_is_reported_as_a_validation_error(): void
    {
        $owner = User::factory()->create();
        $genre = Genre::create(['name' => '登録競合テスト']);
        $input = $this->input($genre);

        Book::creating(function (Book $book): void {
            DB::table('books')->insert($book->getAttributes());
        });

        $this->actingAs($owner)->post(route('books.store'), $input)
            ->assertRedirect(route('books.create'))
            ->assertSessionHasErrors(['isbn' => 'このISBNは既に登録されています。'])
            ->assertSessionHasInput('genres', $input['genres']);

        $this->assertDatabaseMissing('books', ['isbn' => $input['isbn']]);
    }

    public function test_a_genre_link_failure_rolls_back_the_book_and_other_links(): void
    {
        $owner = User::factory()->create();
        $first = Genre::create(['name' => '登録巻戻しテスト1']);
        $second = Genre::create(['name' => '登録巻戻しテスト2']);
        $input = array_replace($this->input($first), ['genres' => [$first->id, $second->id]]);

        Book::created(function () use ($second): void {
            $second->delete();
        });

        $this->actingAs($owner)->post(route('books.store'), $input)->assertInternalServerError();

        $this->assertDatabaseMissing('books', ['isbn' => $input['isbn']]);
        $this->assertDatabaseMissing('book_genre', ['genre_id' => $first->id]);
        $this->assertDatabaseHas('genres', ['id' => $second->id]);
    }

    public function test_a_different_unique_constraint_violation_is_not_reported_as_an_isbn_error(): void
    {
        $owner = User::factory()->create();
        $genre = Genre::create(['name' => 'ISBN以外の一意性テスト']);
        $input = $this->input($genre);

        Book::created(function () use ($genre): void {
            Genre::create(['name' => $genre->name]);
        });

        $this->actingAs($owner)->post(route('books.store'), $input)
            ->assertInternalServerError()
            ->assertSessionHasNoErrors()
            ->assertSessionMissing('success');

        $this->assertDatabaseMissing('books', ['isbn' => $input['isbn']]);
        $this->assertDatabaseMissing('book_genre', ['genre_id' => $genre->id]);
        $this->assertSame(1, Genre::where('name', $genre->name)->count());
    }

    #[DataProvider('genreIdInputs')]
    public function test_genre_id_types_are_validated(array $genreIds, ?string $message): void
    {
        $owner = User::factory()->create();
        $genre = new Genre(['name' => 'ジャンルID型検証']);
        $genre->id = 1;
        $genre->save();

        $input = array_replace($this->input($genre), ['genres' => $genreIds]);
        $response = $this->actingAs($owner)->json(
            'POST', route('books.store'), $input, [], JSON_PRESERVE_ZERO_FRACTION
        );

        if ($message === null) {
            $book = Book::where('isbn', $input['isbn'])->sole();
            $response->assertRedirect(route('books.show', $book));
            $this->assertDatabaseHas('book_genre', ['book_id' => $book->id, 'genre_id' => $genre->id]);

            return;
        }

        $response->assertUnprocessable()->assertJsonValidationErrors('genres.0');
        $this->assertSame($message, $response->json('errors')['genres.0'][0]);
        $this->assertDatabaseMissing('books', ['isbn' => $input['isbn']]);
        $this->assertDatabaseMissing('book_genre', ['genre_id' => $genre->id]);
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

    private function input(Genre $genre): array
    {
        return [
            'title' => '登録テスト書籍',
            'author' => '登録テスト著者',
            'isbn' => '0012345678901',
            'published_date' => '1000-01-01',
            'genres' => [(string) $genre->id],
        ];
    }

    private function createGenre(string $name, string $createdAt): Genre
    {
        $genre = new Genre(['name' => $name]);
        $genre->created_at = $createdAt;
        $genre->save();

        return $genre;
    }
}
