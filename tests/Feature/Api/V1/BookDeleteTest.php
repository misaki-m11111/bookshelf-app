<?php

namespace Tests\Feature\Api\V1;

use App\Models\Book;
use App\Models\Genre;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\DatabaseTestCase;

class BookDeleteTest extends DatabaseTestCase
{
    use DatabaseTransactions;

    public function test_guests_can_delete_only_the_target_book_and_its_related_data(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $book = $this->createBook($owner, '削除対象の書籍', '9990000050001');
        $retainedBook = $this->createBook($owner, '削除対象外の書籍', '9990000050002');
        $genre = Genre::create(['name' => '共有ジャンル']);
        $book->genres()->attach($genre);
        $retainedBook->genres()->attach($genre);
        $book->favoritedByUsers()->attach([$owner->id, $otherUser->id]);
        $retainedBook->favoritedByUsers()->attach($otherUser);

        $ownerReview = $book->reviews()->create(['user_id' => $owner->id, 'rating' => 3, 'comment' => '登録者のレビュー']);
        $otherReview = $book->reviews()->create(['user_id' => $otherUser->id, 'rating' => 4, 'comment' => '別の利用者のレビュー']);
        $retainedReview = $retainedBook->reviews()->create(['user_id' => $otherUser->id, 'rating' => 5, 'comment' => '削除対象外のレビュー']);
        $ownerReview->likedByUsers()->attach($otherUser);
        $otherReview->likedByUsers()->attach([$owner->id, $otherUser->id]);
        $retainedReview->likedByUsers()->attach($otherUser);

        $url = route('api.v1.books.destroy', $book);
        $this->delete($url)->assertNoContent();

        $this->assertModelMissing($book);
        $this->assertDatabaseMissing('reviews', ['book_id' => $book->id]);
        $this->assertDatabaseMissing('review_likes', ['review_id' => $ownerReview->id]);
        $this->assertDatabaseMissing('review_likes', ['review_id' => $otherReview->id]);
        $this->assertDatabaseMissing('favorites', ['book_id' => $book->id]);
        $this->assertDatabaseMissing('book_genre', ['book_id' => $book->id]);

        $this->assertModelExists($owner);
        $this->assertModelExists($otherUser);
        $this->assertModelExists($genre);
        $this->assertModelExists($retainedBook);
        $this->assertModelExists($retainedReview);
        $this->assertDatabaseHas('review_likes', ['review_id' => $retainedReview->id, 'user_id' => $otherUser->id]);
        $this->assertDatabaseHas('favorites', ['book_id' => $retainedBook->id, 'user_id' => $otherUser->id]);
        $this->assertDatabaseHas('book_genre', ['book_id' => $retainedBook->id, 'genre_id' => $genre->id]);

        $this->get(route('api.v1.books.show', $book))
            ->assertNotFound()
            ->assertExactJson(['message' => 'Not Found']);
        $this->delete($url)
            ->assertNotFound()
            ->assertExactJson(['message' => 'Not Found']);
    }

    public function test_deleting_a_missing_book_returns_json_without_an_accept_header(): void
    {
        $book = $this->createBook(User::factory()->create(), '削除対象外の書籍', '9990000050001');
        $missingId = (int) Book::query()->max('id') + 1;

        $this->delete(route('api.v1.books.destroy', $missingId))
            ->assertNotFound()
            ->assertExactJson(['message' => 'Not Found']);

        $this->assertModelExists($book);
    }

    private function createBook(User $owner, string $title, string $isbn): Book
    {
        return $owner->books()->create([
            'title' => $title,
            'author' => '削除テスト著者',
            'isbn' => $isbn,
            'published_date' => '2025-06-09',
        ]);
    }
}
