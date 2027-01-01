<?php

namespace Tests\Feature\Books;

use App\Models\Book;
use App\Models\Genre;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\DatabaseTestCase;

class BookIndexTest extends DatabaseTestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_guests_can_view_the_empty_home_page(): void
    {
        $this->assertSame(url('/'), route('books.index'));

        $this->get('/')
            ->assertOk()
            ->assertSee('書籍が見つかりませんでした。')
            ->assertSee('href="'.route('login').'"', false)
            ->assertSee('href="'.route('register').'"', false)
            ->assertSee('href="'.route('books.create').'"', false)
            ->assertSeeText('書籍を登録')
            ->assertSee('href="'.route('ranking.index').'"', false)
            ->assertSeeText('ランキング');
    }

    public function test_signed_in_users_can_view_the_list_and_the_success_message(): void
    {
        $user = User::factory()->create();
        $book = $this->createBook($user, 1);

        $this->actingAs($user)
            ->withSession(['success' => 'ログインしました。'])
            ->get('/')
            ->assertOk()
            ->assertSeeText($book->title)
            ->assertSeeText('ログインしました。')
            ->assertSee('action="'.route('logout').'"', false)
            ->assertSee('href="'.route('favorites.index').'"', false)
            ->assertSeeText('お気に入り')
            ->assertSee('href="'.route('genres.index').'"', false)
            ->assertSeeText('ジャンル管理')
            ->assertSee('href="'.route('books.create').'"', false)
            ->assertSeeText('書籍登録');
    }

    public function test_books_are_paginated_by_creation_time_then_id_in_descending_order(): void
    {
        $user = User::factory()->create();
        $oldest = $this->createBook($user, 1, ['created_at' => '2026-01-01 10:00:00']);
        $newest = $this->createBook($user, 2, ['created_at' => '2026-01-03 10:00:00']);
        $sameDate = collect(range(3, 11))->map(fn (int $number) => $this->createBook($user, $number));
        $firstPage = $sameDate->reverse()->prepend($newest);

        $this->get('/')
            ->assertOk()
            ->assertViewHas('books', fn ($books) => $books->total() === 11 && $books->count() === 10)
            ->assertSeeTextInOrder($firstPage->pluck('title')->all())
            ->assertDontSeeText($oldest->title)
            ->assertSee('?page=2');

        $this->get('/?page=2')
            ->assertOk()
            ->assertViewHas('books', fn ($books) => $books->currentPage() === 2 && $books->count() === 1)
            ->assertSeeText($oldest->title)
            ->assertDontSeeText($newest->title);
    }

    public function test_cards_display_book_information_and_only_display_averages_for_reviewed_books(): void
    {
        $user = User::factory()->create();
        $reviewer = User::factory()->create();
        $book = $this->createBook($user, 1, ['image_url' => 'https://example.test/cover.jpg']);
        $unreviewed = $this->createBook($user, 2);
        $book->genres()->attach([
            Genre::create(['name' => '一覧テスト小説'])->id,
            Genre::create(['name' => '一覧テスト歴史'])->id,
        ]);
        $book->reviews()->create(['user_id' => $user->id, 'rating' => 4, 'comment' => 'レビュー1']);
        $book->reviews()->create(['user_id' => $reviewer->id, 'rating' => 5, 'comment' => 'レビュー2']);

        $response = $this->get('/')
            ->assertOk()
            ->assertSeeText($book->title)
            ->assertSeeText($book->author)
            ->assertSeeText('一覧テスト小説')
            ->assertSeeText('一覧テスト歴史')
            ->assertSee($book->image_url)
            ->assertSeeText($unreviewed->title)
            ->assertSeeText('画像なし')
            ->assertSeeText('(4.5)');

        $this->assertSame(1, substr_count($response->getContent(), 'text-yellow-500'));
        $response->assertSee('href="'.route('books.show', $book).'"', false)
            ->assertSee('href="'.route('books.show', $unreviewed).'"', false);
    }

    public function test_genre_and_review_queries_do_not_increase_with_the_number_of_books(): void
    {
        $user = User::factory()->create();
        $genre = Genre::create(['name' => '一括取得テスト']);
        $this->createBook($user, 1)->genres()->attach($genre);
        $queriesForOneBook = $this->listQueries();

        foreach (range(2, 5) as $number) {
            $this->createBook($user, $number)->genres()->attach($genre);
        }
        $queriesForFiveBooks = $this->listQueries();

        $this->assertCount(2, array_filter($queriesForFiveBooks, fn (string $sql) => str_contains($sql, '`genres`')));
        $this->assertCount(1, array_filter($queriesForFiveBooks, fn (string $sql) => str_contains($sql, '`reviews`')));
        $this->assertCount(count($queriesForOneBook), $queriesForFiveBooks);
    }

    private function createBook(User $user, int $number, array $attributes = []): Book
    {
        $book = $user->books()->make(array_replace([
            'title' => sprintf('一覧テスト書籍%02d', $number),
            'author' => '一覧テスト著者',
            'isbn' => sprintf('999000000%04d', $number),
            'published_date' => '2025-01-01',
        ], $attributes));
        $book->created_at = $attributes['created_at'] ?? '2026-01-02 10:00:00';
        $book->save();

        return $book;
    }

    private function listQueries(): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        try {
            $this->get('/')->assertOk();

            return array_column(DB::getQueryLog(), 'query');
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }
}
