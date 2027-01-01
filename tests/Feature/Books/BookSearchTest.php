<?php

namespace Tests\Feature\Books;

use App\Models\Book;
use App\Models\Genre;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\DatabaseTestCase;

class BookSearchTest extends DatabaseTestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_keyword_and_genre_filter_work_together_and_treat_wildcards_as_text(): void
    {
        $owner = User::factory()->create();
        $chosen = Genre::create(['name' => '検索対象']);
        $other = Genre::create(['name' => '検索対象外']);
        $title = $this->book($owner, 1, ['title' => '100%_の本']);
        $author = $this->book($owner, 2, ['author' => '100%_の著者']);
        $wrongGenre = $this->book($owner, 3, ['title' => '100%_の別ジャンル']);
        $wrongText = $this->book($owner, 4, ['title' => '100XYの本']);
        $title->genres()->attach($chosen);
        $author->genres()->attach($chosen);
        $wrongGenre->genres()->attach($other);
        $wrongText->genres()->attach($chosen);

        $this->get(route('books.index', ['keyword' => '100%_', 'genre' => $chosen->id]))
            ->assertOk()
            ->assertSeeText($title->title)
            ->assertSeeText($author->title)
            ->assertDontSeeText($wrongGenre->title)
            ->assertDontSeeText($wrongText->title)
            ->assertSeeText('検索結果: 2件');
    }

    public function test_sorts_use_the_approved_tie_breakers_and_put_unreviewed_books_last(): void
    {
        $owner = User::factory()->create();
        $first = $this->book($owner, 1, ['title' => '同じ題名', 'created_at' => '2026-01-01 00:00:00']);
        $second = $this->book($owner, 2, ['title' => '同じ題名', 'created_at' => '2026-01-01 00:00:00']);
        $third = $this->book($owner, 3, ['title' => '別の題名', 'created_at' => '2026-01-02 00:00:00']);
        $fourth = $this->book($owner, 4, ['title' => '高評価', 'created_at' => '2026-01-03 00:00:00']);
        $reviewer = User::factory()->create();
        foreach ([$first, $second] as $book) {
            $book->reviews()->create(['user_id' => $reviewer->id, 'rating' => 4, 'comment' => '感想']);
        }
        $fourth->reviews()->create(['user_id' => $reviewer->id, 'rating' => 5, 'comment' => '感想']);

        foreach ([
            'latest' => [$fourth->id, $third->id, $second->id, $first->id],
            'oldest' => [$first->id, $second->id, $third->id, $fourth->id],
            'title' => [$third->id, $first->id, $second->id, $fourth->id],
            'rating' => [$fourth->id, $first->id, $second->id, $third->id],
        ] as $sort => $expected) {
            $this->get(route('books.index', ['sort' => $sort]))
                ->assertOk()
                ->assertViewHas('books', fn ($books) => $books->pluck('id')->all() === $expected);
        }
    }

    public function test_conditions_and_total_are_preserved_across_pages_and_out_of_range_is_empty(): void
    {
        $owner = User::factory()->create();
        $genre = Genre::create(['name' => 'ページ検索']);
        for ($i = 1; $i <= 11; $i++) {
            $this->book($owner, $i, ['title' => sprintf('検索対象%02d', $i)])->genres()->attach($genre);
        }
        $filters = ['keyword' => '検索対象', 'genre' => $genre->id, 'sort' => 'oldest'];

        $response = $this->get(route('books.index', $filters))
            ->assertOk()
            ->assertSeeText('検索結果: 11件')
            ->assertViewHas('books', fn ($books) => $books->count() === 10 && $books->total() === 11);
        $next = $response->viewData('books')->nextPageUrl();
        $this->assertNotNull($next);
        parse_str((string) parse_url($next, PHP_URL_QUERY), $nextFilters);
        $this->assertSame('検索対象', $nextFilters['keyword'] ?? null);
        $this->assertSame((string) $genre->id, $nextFilters['genre'] ?? null);
        $this->assertSame('oldest', $nextFilters['sort'] ?? null);
        $this->get($next)->assertOk()->assertSeeText('検索結果: 11件')
            ->assertViewHas('books', fn ($books) => $books->currentPage() === 2 && $books->count() === 1);
        $this->get(route('books.index', $filters + ['page' => 3]))->assertOk()
            ->assertSeeText('書籍が見つかりませんでした。')
            ->assertViewHas('books', fn ($books) => $books->total() === 11 && $books->isEmpty());
    }

    public function test_invalid_parameters_show_errors_without_results_and_keep_valid_inputs(): void
    {
        $owner = User::factory()->create();
        $book = $this->book($owner, 1, ['title' => '表示しない本']);
        $genre = Genre::create(['name' => '選択ジャンル']);

        $this->get(route('books.index', ['keyword' => '検索語', 'genre' => $genre->id, 'sort' => 'invalid', 'page' => 0]))
            ->assertStatus(422)
            ->assertSeeText('並び順を選択肢から選んでください。')
            ->assertSeeText('ページ番号は1以上で指定してください。')
            ->assertSee('value="検索語"', false)
            ->assertSee('value="'.$genre->id.'" selected', false)
            ->assertDontSeeText($book->title);

        $this->get(route('books.index', ['genre' => 999999999]))->assertStatus(422)
            ->assertSeeText('存在するジャンルを選択してください。');
        $this->get(route('books.index', ['keyword' => ['不正']]))->assertStatus(422)
            ->assertSeeText('キーワードは文字列で入力してください。');
        $this->get(route('books.index', ['keyword' => str_repeat('あ', 256)]))->assertOk()
            ->assertSeeText('書籍が見つかりませんでした。');
    }

    private function book(User $owner, int $number, array $attributes = []): Book
    {
        $book = $owner->books()->make(array_replace([
            'title' => sprintf('検証用書籍%02d', $number),
            'author' => '検証用著者',
            'isbn' => sprintf('998000000%04d', $number),
            'published_date' => '2025-01-01',
        ], $attributes));
        $book->save();

        return $book;
    }
}
