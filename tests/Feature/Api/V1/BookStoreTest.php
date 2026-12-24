<?php

namespace Tests\Feature\Api\V1;

use App\Models\Book;
use App\Models\Genre;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\DatabaseTestCase;

class BookStoreTest extends DatabaseTestCase
{
    use DatabaseTransactions;

    public function test_guests_can_register_a_book_for_an_existing_user(): void
    {
        $owner = User::factory()->create();
        $first = Genre::create(['name' => '小説']);
        $second = Genre::create(['name' => '歴史']);
        $input = $this->input($owner, $first);
        $input['genres'][] = $second->id;

        $response = $this->postJson(route('api.v1.books.store'), $input)->assertCreated();

        $book = Book::where('isbn', $input['isbn'])->sole();
        $location = route('api.v1.books.show', $book);
        $response->assertHeader('Location', $location)
            ->assertJsonPath('data.id', $book->id)
            ->assertJsonPath('data.published_date', $input['published_date'])
            ->assertJsonPath('data.description', null)
            ->assertJsonPath('data.image_url', null)
            ->assertJsonPath('data.average_rating', null)
            ->assertJsonPath('data.reviews_count', 0)
            ->assertJsonPath('data.reviews', [])
            ->assertJsonMissingPath('data.user_id')
            ->assertJsonCount(2, 'data.genres')
            ->assertJsonFragment(['id' => $first->id, 'name' => $first->name])
            ->assertJsonFragment(['id' => $second->id, 'name' => $second->name]);

        $this->assertDatabaseHas('books', [
            'id' => $book->id,
            'user_id' => $owner->id,
            'title' => $input['title'],
            'author' => $input['author'],
            'description' => null,
            'image_url' => null,
        ]);
        $this->assertDatabaseHas('book_genre', ['book_id' => $book->id, 'genre_id' => $first->id]);
        $this->assertDatabaseHas('book_genre', ['book_id' => $book->id, 'genre_id' => $second->id]);
        $this->getJson($location)->assertOk()->assertExactJson($response->json());
    }

    public function test_the_owner_id_must_be_in_the_json_body_and_refer_to_an_existing_user(): void
    {
        $owner = User::factory()->create();
        $genre = Genre::create(['name' => '小説']);
        $input = $this->input($owner, $genre);
        $url = route('api.v1.books.store');
        unset($input['user_id']);

        $this->postJson($url.'?user_id='.$owner->id, $input)
            ->assertUnprocessable()
            ->assertJsonPath('errors.user_id.0', '登録者IDを指定してください。');

        $missingId = (int) User::query()->max('id') + 1;
        $this->postJson($url, $input + ['user_id' => $missingId])
            ->assertUnprocessable()
            ->assertJsonPath('errors.user_id.0', '存在する登録者IDを指定してください。');

        $this->postJson($url, $input + ['user_id' => true])
            ->assertUnprocessable()
            ->assertJsonPath('errors.user_id.0', '登録者IDは整数で指定してください。');

        $this->assertDatabaseMissing('books', ['isbn' => $input['isbn']]);
    }

    public function test_invalid_json_and_unsupported_media_types_return_json_errors(): void
    {
        $url = route('api.v1.books.store');

        $this->call('POST', $url, [], [], [], ['CONTENT_TYPE' => 'application/json'], '{"title":')
            ->assertStatus(400)
            ->assertExactJson(['message' => 'Bad Request']);

        $this->post($url, ['title' => '書籍'], ['Content-Type' => 'application/x-www-form-urlencoded'])
            ->assertStatus(415)
            ->assertExactJson(['message' => 'Unsupported Media Type']);
    }

    public function test_an_existing_isbn_is_rejected_with_a_japanese_validation_message(): void
    {
        $owner = User::factory()->create();
        $genre = Genre::create(['name' => '小説']);
        $input = $this->input($owner, $genre);
        $owner->books()->create(collect($input)->except('genres')->all());

        $this->postJson(route('api.v1.books.store'), $input)
            ->assertUnprocessable()
            ->assertJsonPath('errors.isbn.0', 'このISBNは既に登録されています。');

        $this->assertSame(1, Book::where('isbn', $input['isbn'])->count());
    }

    public function test_an_isbn_collision_during_insert_is_reported_as_a_validation_error(): void
    {
        $owner = User::factory()->create();
        $genre = Genre::create(['name' => '小説']);
        $input = $this->input($owner, $genre);

        Book::creating(function (Book $book): void {
            DB::table('books')->insert($book->getAttributes());
        });

        $this->postJson(route('api.v1.books.store'), $input)
            ->assertUnprocessable()
            ->assertJsonPath('errors.isbn.0', 'このISBNは既に登録されています。');

        $this->assertDatabaseMissing('books', ['isbn' => $input['isbn']]);
        $this->assertDatabaseMissing('book_genre', ['genre_id' => $genre->id]);
    }

    private function input(User $owner, Genre $genre): array
    {
        return [
            'title' => 'API登録テスト書籍',
            'author' => '著者',
            'isbn' => '9990000020001',
            'published_date' => '2025-01-01',
            'genres' => [$genre->id],
            'user_id' => $owner->id,
        ];
    }
}
