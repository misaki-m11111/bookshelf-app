<?php

namespace Tests\Feature\Books;

use App\Models\Book;
use App\Models\Genre;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\DatabaseTestCase;

class BookShowTest extends DatabaseTestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_guests_can_view_book_details_and_return_to_the_list(): void
    {
        $author = User::factory()->create(['name' => 'レビュー投稿者']);
        $book = $this->createBook($author, [
            'description' => '詳細テストの説明',
            'image_url' => 'https://example.test/detail.jpg',
        ]);
        $book->genres()->attach([
            Genre::create(['name' => '詳細テスト小説'])->id,
            Genre::create(['name' => '詳細テスト歴史'])->id,
        ]);
        $review = $this->createReview($book, $author, '詳細テストの感想', '2026-01-01 18:00:00');
        $review->likedByUsers()->attach(User::factory()->count(2)->create()->modelKeys());

        $this->get(route('books.show', $book))
            ->assertOk()
            ->assertViewIs('books.show')
            ->assertSeeText($book->title)
            ->assertSeeText($book->author)
            ->assertSeeText($book->isbn)
            ->assertSeeText('2025-01-01')
            ->assertSeeText($book->description)
            ->assertSee($book->image_url)
            ->assertSeeText('詳細テスト小説')
            ->assertSeeText('詳細テスト歴史')
            ->assertSeeText($author->name)
            ->assertSeeText('詳細テストの感想')
            ->assertSeeText('★★★★☆')
            ->assertSeeText('2026/01/02')
            ->assertSeeText('いいね (2)')
            ->assertSee('href="'.route('books.index').'"', false)
            ->assertSeeText('一覧に戻る')
            ->assertSeeText('レビューを投稿するには')
            ->assertDontSee('action="'.route('reviews.store', $book).'"', false);
    }

    public function test_a_signed_in_non_owner_can_see_reviews_in_order_and_available_actions(): void
    {
        $owner = User::factory()->create();
        $visitor = User::factory()->create();
        $book = $this->createBook($owner);
        [$reviewer, $otherReviewer] = User::factory()->count(2)->create()->all();
        $this->createReview($book, $owner, '先に作成された新しいレビュー', '2026-01-03 12:00:00');
        $this->createReview($book, $reviewer, '同日時の小さいID', '2026-01-02 12:00:00');
        $this->createReview($book, $otherReviewer, '同日時の大きいID', '2026-01-02 12:00:00');

        $this->actingAs($visitor)->get(route('books.show', $book))
            ->assertOk()
            ->assertSeeTextInOrder(['先に作成された新しいレビュー', '同日時の大きいID', '同日時の小さいID'])
            ->assertSeeText('いいね (0)')
            ->assertSee('action="'.route('reviews.store', $book).'"', false)
            ->assertDontSeeText('編集')
            ->assertDontSeeText('削除')
            ->assertSee('action="'.route('favorites.toggle', $book).'"', false)
            ->assertSee('title="お気に入りに追加"', false);
    }

    public function test_empty_optional_fields_and_reviews_render_successfully(): void
    {
        $book = $this->createBook(User::factory()->create());

        $this->get(route('books.show', $book))
            ->assertOk()
            ->assertSeeText('画像なし')
            ->assertSeeText('まだレビューはありません。')
            ->assertDontSeeText('説明:')
            ->assertDontSeeText('いいね (');
    }

    public function test_a_missing_book_returns_not_found(): void
    {
        $missingId = (int) Book::query()->max('id') + 1;

        $this->get(route('books.show', ['book' => $missingId]))->assertNotFound();
    }

    public function test_review_author_and_like_queries_do_not_increase_with_review_count(): void
    {
        $owner = User::factory()->create();
        $book = $this->createBook($owner);
        $this->createReview($book, $owner, '最初のレビュー', '2026-01-01 12:00:00');
        $queriesForOne = $this->detailQueries($book);

        foreach (User::factory()->count(3)->create() as $reviewer) {
            $this->createReview($book, $reviewer, '追加レビュー', '2026-01-02 12:00:00');
        }
        $queriesForFour = $this->detailQueries($book);

        $this->assertCount(count($queriesForOne), $queriesForFour);
        $this->assertCount(1, array_filter($queriesForFour, fn (string $sql) => str_starts_with($sql, 'select * from `users`')));
        $this->assertCount(1, array_filter($queriesForFour, fn (string $sql) => str_contains($sql, '`review_likes`')));
    }

    private function createBook(User $owner, array $attributes = []): Book
    {
        return $owner->books()->create(array_replace([
            'title' => '詳細テスト書籍',
            'author' => '詳細テスト著者',
            'isbn' => '9980000000001',
            'published_date' => '2025-01-01',
        ], $attributes));
    }

    private function createReview(Book $book, User $author, string $comment, string $createdAt): Review
    {
        $review = $book->reviews()->make([
            'user_id' => $author->id,
            'rating' => 4,
            'comment' => $comment,
        ]);
        $review->created_at = $createdAt;
        $review->save();

        return $review;
    }

    private function detailQueries(Book $book): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        try {
            $this->get(route('books.show', $book))->assertOk();

            return array_column(DB::getQueryLog(), 'query');
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }
}
