<?php

namespace Tests\Feature\Api\V1;

use App\Models\Book;
use App\Models\Genre;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\DatabaseTestCase;

class BookUpdateTest extends DatabaseTestCase
{
    use DatabaseTransactions;

    public function test_a_guest_can_transfer_ownership_and_web_permissions_follow_the_new_owner(): void
    {
        $formerOwner = User::factory()->create();
        $newOwner = User::factory()->create();
        $book = $this->createBook($formerOwner);
        $oldGenre = Genre::create(['name' => '小説']);
        $newGenre = Genre::create(['name' => '歴史']);
        $book->genres()->attach($oldGenre);
        $review = $book->reviews()->create([
            'user_id' => $formerOwner->id,
            'rating' => 4,
            'comment' => '感想',
        ]);
        $book->favoritedByUsers()->attach($formerOwner);
        $review->likedByUsers()->attach($formerOwner);

        $editUrl = route('books.edit', $book);
        $webUpdateUrl = route('books.update', $book);
        $webDeleteUrl = route('books.destroy', $book);
        $this->withoutVite()->actingAs($formerOwner)->get($editUrl)->assertOk();
        $this->app['auth']->guard('web')->forgetUser();
        $this->flushSession();
        $this->assertGuest('web');

        $input = $this->input($book, $newOwner, $newGenre);
        $response = $this->putJson(route('api.v1.books.update', $book), $input)
            ->assertOk()
            ->assertJsonPath('data.id', $book->id)
            ->assertJsonPath('data.isbn', $book->isbn)
            ->assertJsonPath('data.description', $book->description)
            ->assertJsonPath('data.image_url', $book->image_url)
            ->assertJsonPath('data.genres', [['id' => $newGenre->id, 'name' => $newGenre->name]])
            ->assertJsonPath('data.average_rating', 4)
            ->assertJsonPath('data.reviews_count', 1)
            ->assertJsonPath('data.reviews.0.user.name', $formerOwner->name);

        $this->getJson(route('api.v1.books.show', $book))->assertOk()->assertExactJson($response->json());
        $this->assertDatabaseHas('books', [
            'id' => $book->id,
            'user_id' => $newOwner->id,
            'title' => $input['title'],
            'description' => $book->description,
            'image_url' => $book->image_url,
        ]);
        $this->assertDatabaseMissing('book_genre', ['book_id' => $book->id, 'genre_id' => $oldGenre->id]);
        $this->assertDatabaseHas('reviews', ['id' => $review->id, 'user_id' => $formerOwner->id]);
        $this->assertDatabaseHas('favorites', ['book_id' => $book->id, 'user_id' => $formerOwner->id]);
        $this->assertDatabaseHas('review_likes', ['review_id' => $review->id, 'user_id' => $formerOwner->id]);

        $this->actingAs($formerOwner)->get($editUrl)->assertForbidden();
        $this->put($webUpdateUrl, $input)->assertForbidden();
        $this->delete($webDeleteUrl)->assertForbidden();
        $this->get(route('books.show', $book))->assertOk()
            ->assertDontSee('href="'.$editUrl.'"', false)
            ->assertDontSee('action="'.$webDeleteUrl.'"', false);
        $this->assertDatabaseHas('books', ['id' => $book->id, 'user_id' => $newOwner->id, 'title' => $input['title']]);

        $this->actingAs($newOwner)->get($editUrl)->assertOk();
        $this->get(route('books.show', $book))->assertOk()
            ->assertSee('href="'.$editUrl.'"', false)
            ->assertSee('action="'.$webDeleteUrl.'"', false);
        $this->put($webUpdateUrl, $input)->assertRedirect(route('books.show', $book));
        $this->delete($webDeleteUrl)->assertRedirect(route('books.index'));
    }

    public function test_null_and_empty_string_clear_optional_fields(): void
    {
        $owner = User::factory()->create();
        $book = $this->createBook($owner);
        $genre = Genre::create(['name' => '小説']);
        $input = $this->input($book, $owner, $genre) + ['description' => null, 'image_url' => ''];

        $this->putJson(route('api.v1.books.update', $book), $input)
            ->assertOk()
            ->assertJsonPath('data.description', null)
            ->assertJsonPath('data.image_url', null);

        $this->assertDatabaseHas('books', [
            'id' => $book->id,
            'user_id' => $owner->id,
            'description' => null,
            'image_url' => null,
        ]);
    }

    public function test_another_books_isbn_rejects_the_entire_update(): void
    {
        $owner = User::factory()->create();
        $newOwner = User::factory()->create();
        $book = $this->createBook($owner);
        $otherBook = $this->createBook($owner, '9990000040002');
        $oldGenre = Genre::create(['name' => '小説']);
        $newGenre = Genre::create(['name' => '歴史']);
        $book->genres()->attach($oldGenre);
        $input = $this->input($book, $newOwner, $newGenre);
        $input['isbn'] = $otherBook->isbn;

        $this->putJson(route('api.v1.books.update', $book), $input)
            ->assertUnprocessable()
            ->assertJsonPath('errors.isbn.0', 'このISBNは既に登録されています。');

        $this->assertDatabaseHas('books', [
            'id' => $book->id,
            'user_id' => $owner->id,
            'title' => $book->title,
            'isbn' => $book->isbn,
        ]);
        $this->assertDatabaseHas('book_genre', ['book_id' => $book->id, 'genre_id' => $oldGenre->id]);
        $this->assertDatabaseMissing('book_genre', ['book_id' => $book->id, 'genre_id' => $newGenre->id]);
    }

    public function test_a_genre_link_failure_rolls_back_the_book_update_and_owner_transfer(): void
    {
        $owner = User::factory()->create();
        $newOwner = User::factory()->create();
        $book = $this->createBook($owner);
        $oldGenre = Genre::create(['name' => '小説']);
        $newGenre = Genre::create(['name' => '歴史']);
        $book->genres()->attach($oldGenre);

        Book::updated(function () use ($newGenre): void {
            $newGenre->delete();
        });

        $this->putJson(route('api.v1.books.update', $book), $this->input($book, $newOwner, $newGenre))
            ->assertInternalServerError()
            ->assertJsonStructure(['message']);

        $this->assertDatabaseHas('books', [
            'id' => $book->id,
            'user_id' => $owner->id,
            'title' => $book->title,
        ]);
        $this->assertSame([$oldGenre->id], $book->genres()->get()->modelKeys());
        $this->assertDatabaseHas('genres', ['id' => $newGenre->id]);
    }

    public function test_invalid_owner_ids_and_a_missing_book_do_not_update_the_existing_book(): void
    {
        $owner = User::factory()->create();
        $book = $this->createBook($owner);
        $genre = Genre::create(['name' => '小説']);
        $input = $this->input($book, $owner, $genre);
        $url = route('api.v1.books.update', $book);
        $missingUserId = (int) User::query()->max('id') + 1;
        $missingBookId = (int) Book::query()->max('id') + 1;

        $this->putJson(route('api.v1.books.update', $missingBookId), $input)
            ->assertNotFound()
            ->assertExactJson(['message' => 'Not Found']);

        unset($input['user_id']);

        $this->putJson($url, $input)
            ->assertUnprocessable()
            ->assertJsonPath('errors.user_id.0', '登録者IDを指定してください。');
        $this->putJson($url, $input + ['user_id' => $missingUserId])
            ->assertUnprocessable()
            ->assertJsonPath('errors.user_id.0', '存在する登録者IDを指定してください。');

        $this->assertDatabaseHas('books', ['id' => $book->id, 'user_id' => $owner->id, 'title' => $book->title]);
        $this->assertDatabaseMissing('book_genre', ['book_id' => $book->id, 'genre_id' => $genre->id]);
    }

    private function createBook(User $owner, string $isbn = '9990000040001'): Book
    {
        return $owner->books()->create([
            'title' => '更新前の書籍',
            'author' => '著者',
            'isbn' => $isbn,
            'published_date' => '2025-01-01',
            'description' => '更新前の説明',
            'image_url' => 'https://example.test/cover.jpg',
        ]);
    }

    private function input(Book $book, User $owner, Genre $genre): array
    {
        return [
            'title' => '更新後の書籍',
            'author' => $book->author,
            'isbn' => $book->isbn,
            'published_date' => '2025-01-01',
            'genres' => [$genre->id],
            'user_id' => $owner->id,
        ];
    }
}
