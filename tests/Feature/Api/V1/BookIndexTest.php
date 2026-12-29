<?php

namespace Tests\Feature\Api\V1;

use App\Models\Book;
use App\Models\Genre;
use App\Models\User;
use Illuminate\Cache\ArrayStore;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\DatabaseTestCase;

class BookIndexTest extends DatabaseTestCase
{
    use DatabaseTransactions;

    public function test_guests_receive_the_public_book_fields_and_review_totals(): void
    {
        $owner = User::factory()->create();
        $book = $this->createBook($owner, 1);
        $unreviewed = $this->createBook($owner, 2);
        $genre = Genre::create(['name' => '小説']);
        $book->genres()->attach($genre);

        foreach ([4, 4, 5] as $rating) {
            $book->reviews()->create([
                'user_id' => User::factory()->create()->id,
                'rating' => $rating,
                'comment' => 'レビュー',
            ]);
        }

        $url = route('api.v1.books.index');

        $this->get($url)->assertOk()->assertExactJson([
            'data' => [
                [
                    'id' => $unreviewed->id,
                    'title' => '書籍2',
                    'author' => '著者',
                    'isbn' => $unreviewed->isbn,
                    'published_date' => '2025-01-01',
                    'image_url' => null,
                    'genres' => [],
                    'average_rating' => null,
                    'reviews_count' => 0,
                ],
                [
                    'id' => $book->id,
                    'title' => '書籍1',
                    'author' => '著者',
                    'isbn' => $book->isbn,
                    'published_date' => '2025-01-01',
                    'image_url' => null,
                    'genres' => [['id' => $genre->id, 'name' => '小説']],
                    'average_rating' => 4.33,
                    'reviews_count' => 3,
                ],
            ],
            'links' => ['first' => $url.'?page=1', 'last' => $url.'?page=1', 'prev' => null, 'next' => null],
            'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 20, 'total' => 2],
        ]);
    }

    public function test_search_combines_literal_keywords_and_genre_and_paginates_in_order(): void
    {
        $owner = User::factory()->create();
        $genre = Genre::create(['name' => '小説']);
        $otherGenre = Genre::create(['name' => '歴史']);
        $newest = $this->createBook($owner, 1, ['title' => '入門100%_版'], '2026-01-03 10:00:00');
        $older = $this->createBook($owner, 2, ['author' => '100%_著者']);
        $sameDate = $this->createBook($owner, 3, ['title' => '100%_入門']);

        foreach ([$newest, $older, $sameDate] as $book) {
            $book->genres()->attach($genre);
        }

        $this->createBook($owner, 4, ['title' => '100XY'])->genres()->attach($genre);
        $this->createBook($owner, 5, ['title' => '100%_別冊'])->genres()->attach($otherGenre);
        $this->createBook($owner, 6, ['author' => '100%_別著者'])->genres()->attach($otherGenre);

        $url = route('api.v1.books.index', ['keyword' => '100%_', 'genre' => $genre->id, 'per_page' => 2]);

        $next = $this->getJson($url)->assertOk()
            ->assertJsonPath('data.0.id', $newest->id)
            ->assertJsonPath('data.1.id', $sameDate->id)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.last_page', 2)
            ->json('links.next');

        $this->getJson($next)->assertOk()
            ->assertJsonPath('data.0.id', $older->id)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('links.next', null);

        $this->getJson($url.'&page='.PHP_INT_MAX)->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta.current_page', PHP_INT_MAX)
            ->assertJsonPath('meta.total', 3);

        $this->getJson(route('api.v1.books.index', ['keyword' => '一致する書籍なし']))->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta.total', 0);
    }

    public function test_invalid_query_parameters_return_japanese_json_errors_without_an_accept_header(): void
    {
        $url = route('api.v1.books.index', [
            'keyword' => str_repeat('あ', 256),
            'genre' => 0,
            'page' => 0,
            'per_page' => 101,
        ]);

        $this->get($url)->assertUnprocessable()
            ->assertJsonStructure(['message', 'errors'])
            ->assertJsonPath('errors.keyword.0', 'キーワードは255文字以内で指定してください。')
            ->assertJsonPath('errors.genre.0', '存在するジャンルを指定してください。')
            ->assertJsonPath('errors.page.0', 'ページ番号は1以上で指定してください。')
            ->assertJsonPath('errors.per_page.0', '1ページあたりの件数は1〜100で指定してください。');

        $this->get(route('api.v1.books.index', [
            'keyword' => ['書籍'],
            'genre' => ['1'],
            'page' => '1.5',
            'per_page' => '',
        ]))->assertUnprocessable()->assertJsonValidationErrors(['keyword', 'genre', 'page', 'per_page']);
    }

    public function test_an_unsupported_method_returns_json_without_an_accept_header(): void
    {
        $this->patch(route('api.v1.books.index'))->assertStatus(405)
            ->assertJsonStructure(['message']);
    }

    public function test_the_api_limits_each_guest_ip_to_sixty_requests_per_minute(): void
    {
        $this->assertInstanceOf(ArrayStore::class, Cache::store(config('cache.limiter'))->getStore());

        $url = route('api.v1.books.index');
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        $this->freezeTime();

        try {
            for ($requestNumber = 1; $requestNumber <= 60; $requestNumber++) {
                $this->get($url)->assertOk();
            }

            $this->get($url)->assertTooManyRequests()
                ->assertExactJson(['message' => 'Too Many Requests']);

            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.11'])
                ->get($url)->assertOk();
        } finally {
            $this->travelBack();
        }
    }

    private function createBook(
        User $owner,
        int $number,
        array $attributes = [],
        string $createdAt = '2026-01-02 10:00:00',
    ): Book {
        $book = $owner->books()->make(array_replace([
            'title' => '書籍'.$number,
            'author' => '著者',
            'isbn' => sprintf('999000000%04d', $number),
            'published_date' => '2025-01-01',
        ], $attributes));
        $book->created_at = $createdAt;
        $book->save();

        return $book;
    }
}
