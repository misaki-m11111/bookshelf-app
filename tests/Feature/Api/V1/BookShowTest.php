<?php

namespace Tests\Feature\Api\V1;

use App\Models\Book;
use App\Models\Genre;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\DatabaseTestCase;

class BookShowTest extends DatabaseTestCase
{
    use DatabaseTransactions;

    public function test_guests_receive_book_details_and_the_same_totals_as_the_index(): void
    {
        $owner = User::factory()->create();
        $reviewer = User::factory()->create(['name' => 'レビュー投稿者']);
        $book = $this->createBook($owner, ['description' => '書籍の説明']);
        $genre = Genre::create(['name' => '小説']);
        $book->genres()->attach($genre);
        $review = $book->reviews()->make([
            'user_id' => $reviewer->id,
            'rating' => 4,
            'comment' => '書籍の感想',
        ]);
        $review->created_at = '2026-01-01 18:00:00';
        $review->save();

        $detail = $this->get(route('api.v1.books.show', $book))
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    'id' => $book->id,
                    'title' => $book->title,
                    'author' => $book->author,
                    'isbn' => $book->isbn,
                    'published_date' => '2025-01-01',
                    'image_url' => null,
                    'genres' => [['id' => $genre->id, 'name' => '小説']],
                    'average_rating' => 4,
                    'reviews_count' => 1,
                    'description' => '書籍の説明',
                    'reviews' => [[
                        'id' => $review->id,
                        'user' => ['name' => 'レビュー投稿者'],
                        'rating' => 4,
                        'comment' => '書籍の感想',
                        'created_at' => '2026-01-01T18:00:00+00:00',
                    ]],
                ],
            ]);

        $this->getJson(route('api.v1.books.index', ['keyword' => $book->title]))
            ->assertOk()
            ->assertJsonPath('data.0.id', $book->id)
            ->assertJsonPath('data.0.average_rating', $detail->json('data.average_rating'))
            ->assertJsonPath('data.0.reviews_count', $detail->json('data.reviews_count'))
            ->assertJsonMissingPath('data.0.description')
            ->assertJsonMissingPath('data.0.reviews');
    }

    public function test_a_book_without_reviews_returns_empty_reviews_and_zero_count(): void
    {
        $book = $this->createBook(User::factory()->create());

        $this->getJson(route('api.v1.books.show', $book))->assertOk()
            ->assertJsonPath('data.description', null)
            ->assertJsonPath('data.reviews', [])
            ->assertJsonPath('data.average_rating', null)
            ->assertJsonPath('data.reviews_count', 0);
    }

    public function test_missing_and_non_numeric_book_ids_return_json_without_an_accept_header(): void
    {
        $book = $this->createBook(User::factory()->create());
        $missingId = (int) Book::query()->max('id') + 1;

        foreach ([$missingId, $book->id.'abc'] as $id) {
            $this->get(route('api.v1.books.show', ['book' => $id]))
                ->assertNotFound()
                ->assertExactJson(['message' => 'Not Found']);
        }
    }

    private function createBook(User $owner, array $attributes = []): Book
    {
        return $owner->books()->create(array_replace([
            'title' => 'API詳細テスト書籍',
            'author' => '著者',
            'isbn' => '9990000010001',
            'published_date' => '2025-01-01',
        ], $attributes));
    }
}
