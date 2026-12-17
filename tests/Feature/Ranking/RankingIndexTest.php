<?php

namespace Tests\Feature\Ranking;

use App\Models\Book;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\DatabaseTestCase;

class RankingIndexTest extends DatabaseTestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_guests_see_only_the_top_ten_reviewed_books_in_average_rating_order(): void
    {
        $owner = User::factory()->create();
        $lowest = $this->createBook($owner, 1);
        $this->createReview($lowest, $owner, 1);
        $unreviewed = $this->createBook($owner, 2);
        $expectedIds = [];
        $expectedTitles = [];

        foreach (range(3, 12) as $number) {
            $book = $this->createBook($owner, $number);
            $rating = $number === 12 ? 5 : 4;
            $this->createReview($book, $owner, $rating);
            $expectedIds[] = $book->id;
            $expectedTitles[] = $book->title;
        }

        // The highest-rated book was created last.
        array_unshift($expectedIds, array_pop($expectedIds));
        array_unshift($expectedTitles, array_pop($expectedTitles));

        $this->assertSame(url('/ranking'), route('ranking.index'));

        $this->get('/ranking')
            ->assertOk()
            ->assertViewIs('ranking.index')
            ->assertViewHas('rankedBooks', fn (Collection $books) => $books->modelKeys() === $expectedIds)
            ->assertSeeTextInOrder($expectedTitles)
            ->assertDontSeeText($lowest->title)
            ->assertDontSeeText($unreviewed->title);
    }

    public function test_books_with_the_same_average_are_ordered_by_review_count_then_book_id(): void
    {
        $owner = User::factory()->create();
        $otherReviewer = User::factory()->create();
        $fewerReviews = $this->createBook($owner, 1);
        $firstOfTwo = $this->createBook($owner, 2);
        $secondOfTwo = $this->createBook($owner, 3);
        $this->createReview($fewerReviews, $owner, 4);

        foreach ([$secondOfTwo, $firstOfTwo] as $book) {
            $this->createReview($book, $owner, 3);
            $this->createReview($book, $otherReviewer, 5);
        }

        $this->get('/ranking')
            ->assertOk()
            ->assertSeeTextInOrder([$firstOfTwo->title, $secondOfTwo->title, $fewerReviews->title]);
    }

    public function test_signed_in_users_see_book_details_and_the_formatted_average(): void
    {
        $owner = User::factory()->create();
        $otherReviewer = User::factory()->create();
        $book = $this->createBook($owner, 1, ['image_url' => 'https://example.test/ranking-cover.jpg']);
        $this->createReview($book, $owner, 4);
        $this->createReview($book, $otherReviewer, 5);

        $this->actingAs($otherReviewer)
            ->get('/ranking')
            ->assertOk()
            ->assertViewHas('rankedBooks', function (Collection $books) use ($book): bool {
                $rankedBook = $books->first();

                return $rankedBook !== null
                    && $rankedBook->is($book)
                    && (float) $rankedBook->reviews_avg_rating === 4.5
                    && (int) $rankedBook->reviews_count === 2;
            })
            ->assertSeeText($book->title)
            ->assertSeeText($book->author)
            ->assertSee('src="'.$book->image_url.'"', false)
            ->assertSee('href="'.route('books.show', $book).'"', false)
            ->assertSeeTextInOrder(['4.50', '(2件のレビュー)', '4.5', '平均評価']);
    }

    public function test_it_shows_an_empty_message_when_no_books_have_reviews(): void
    {
        $book = $this->createBook(User::factory()->create(), 1);

        $this->get('/ranking')
            ->assertOk()
            ->assertViewHas('rankedBooks', fn (Collection $books) => $books->isEmpty())
            ->assertSeeText('まだレビューが投稿された書籍がありません。')
            ->assertDontSeeText($book->title);
    }

    private function createBook(User $owner, int $number, array $attributes = []): Book
    {
        return $owner->books()->create(array_replace([
            'title' => sprintf('ランキングテスト書籍%02d', $number),
            'author' => 'ランキングテスト著者',
            'isbn' => sprintf('999600000%04d', $number),
            'published_date' => '2025-01-01',
        ], $attributes));
    }

    private function createReview(Book $book, User $reviewer, int $rating): void
    {
        $book->reviews()->create([
            'user_id' => $reviewer->id,
            'rating' => $rating,
            'comment' => 'ランキングテストのレビュー',
        ]);
    }
}
