<?php

namespace Tests\Feature\Genres;

use App\Models\Book;
use App\Models\Genre;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\DatabaseTestCase;

class GenreShowTest extends DatabaseTestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_guests_are_redirected_to_login_and_the_detail_url_is_remembered(): void
    {
        $genre = Genre::create(['name' => '詳細認証テスト']);
        $url = route('genres.show', $genre);

        $this->get($url)
            ->assertRedirect(route('login'))
            ->assertSessionHas('url.intended', $url);
    }

    public function test_a_missing_genre_returns_not_found(): void
    {
        $missingId = Genre::query()->max('id') + 1;

        $this->actingAs(User::factory()->create())
            ->get(route('genres.show', $missingId))
            ->assertNotFound();
    }

    public function test_the_index_links_to_an_empty_genre_and_the_detail_links_back(): void
    {
        $genre = Genre::create(['name' => '詳細空表示テスト']);
        $this->actingAs(User::factory()->create());

        $this->get(route('genres.index'))
            ->assertOk()
            ->assertSee('href="'.route('genres.show', $genre).'"', false);

        $this->get(route('genres.show', $genre))
            ->assertOk()
            ->assertSeeText($genre->name)
            ->assertSeeText('このジャンルの書籍はまだ登録されていません。')
            ->assertSeeText('ジャンル一覧に戻る')
            ->assertSee('href="'.route('genres.index').'"', false);
    }

    public function test_only_related_books_are_paginated_in_creation_time_then_id_descending_order(): void
    {
        $user = User::factory()->create();
        $genre = Genre::create(['name' => '詳細ページ分割テスト']);
        $otherGenre = Genre::create(['name' => '別ジャンルラベル']);

        $newest = $this->createBook($user, 1, '2026-01-03 10:00:00');
        $newest->genres()->attach([$genre->id, $otherGenre->id]);

        $sameDateTitles = [];
        foreach (range(2, 10) as $number) {
            $book = $this->createBook($user, $number, '2026-01-02 10:00:00');
            $book->genres()->attach($genre);
            $sameDateTitles[] = $book->title;
        }
        $expectedTitles = [$newest->title, ...array_reverse($sameDateTitles)];

        $oldest = $this->createBook($user, 11, '2026-01-01 10:00:00');
        $oldest->genres()->attach($genre);
        $unrelated = $this->createBook($user, 12, '2026-01-04 10:00:00');
        $unrelated->genres()->attach($otherGenre);

        $this->actingAs($user)
            ->get(route('genres.show', $genre))
            ->assertOk()
            ->assertViewHas('books', fn ($books) => $books->total() === 11 && $books->count() === 10)
            ->assertSeeText($genre->name)
            ->assertSeeTextInOrder($expectedTitles)
            ->assertSeeText($otherGenre->name)
            ->assertSee('href="'.route('books.show', $newest).'"', false)
            ->assertSee('?page=2')
            ->assertDontSeeText($oldest->title)
            ->assertDontSeeText($unrelated->title);

        $this->get(route('genres.show', ['genre' => $genre, 'page' => 2]))
            ->assertOk()
            ->assertViewHas('books', fn ($books) => $books->currentPage() === 2 && $books->count() === 1)
            ->assertSeeText($oldest->title)
            ->assertDontSeeText($newest->title)
            ->assertDontSeeText($unrelated->title);
    }

    private function createBook(User $user, int $number, string $createdAt): Book
    {
        $book = $user->books()->make([
            'title' => sprintf('ジャンル詳細テスト書籍%02d', $number),
            'author' => '詳細テスト著者',
            'isbn' => sprintf('997000000%04d', $number),
            'published_date' => '2025-01-01',
        ]);
        $book->created_at = $createdAt;
        $book->save();

        return $book;
    }
}
