<?php

namespace Tests\Feature\Favorites;

use App\Models\Book;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\DatabaseTestCase;

class FavoriteIndexTest extends DatabaseTestCase
{
    use DatabaseTransactions;

    public function test_the_list_shows_only_the_current_users_books_in_favorite_order_ten_at_a_time(): void
    {
        $this->withoutVite();
        $owner = User::factory()->create();
        $user = User::factory()->create();
        $books = collect();

        foreach (range(1, 11) as $number) {
            $books->push($this->createBook($owner, $number));
        }

        $otherBook = $this->createBook($owner, 12);
        $owner->favoriteBooks()->attach($otherBook);

        foreach ($books->reverse() as $index => $book) {
            $registeredAt = $index === 1 ? '2026-01-02 10:00:00' : '2026-01-01 10:00:00';
            $user->favoriteBooks()->attach($book, [
                'created_at' => $registeredAt,
                'updated_at' => $registeredAt,
            ]);
        }

        $firstPageIds = [$books[1]->id, $books[0]->id, ...$books->slice(2, 8)->pluck('id')->all()];

        $this->actingAs($user)->get(route('favorites.index'))
            ->assertOk()
            ->assertViewHas('books', fn ($page) => $page->total() === 11
                && $page->perPage() === 10
                && $page->getCollection()->modelKeys() === $firstPageIds)
            ->assertSee('href="'.route('books.show', $books[0]).'"', false)
            ->assertDontSeeText($otherBook->title);

        $this->get(route('favorites.index', ['page' => 2]))
            ->assertOk()
            ->assertViewHas('books', fn ($page) => $page->getCollection()->modelKeys() === [$books[10]->id])
            ->assertSeeText($books[10]->title)
            ->assertDontSeeText($otherBook->title);
    }

    public function test_removal_keeps_the_page_until_it_disappears_and_replay_does_not_add_the_book(): void
    {
        $user = User::factory()->create();
        $books = collect();

        foreach (range(1, 12) as $number) {
            $books->push($this->createBook($user, $number));
        }

        $user->favoriteBooks()->attach($books->pluck('id')->all());
        $secondPage = route('favorites.index', ['page' => 2]);
        $firstPage = route('favorites.index', ['page' => 1]);
        $firstRemoval = route('favorites.toggle', $books[0]);

        $this->actingAs($user)->post($firstRemoval, ['page' => 2])
            ->assertRedirect($secondPage)
            ->assertSessionHas('success', 'お気に入りを解除しました。');

        $this->post($firstRemoval, ['page' => 2])
            ->assertRedirect($secondPage)
            ->assertSessionMissing('success');
        $this->assertSame(11, $user->favoriteBooks()->count());
        $this->assertDatabaseMissing('favorites', ['user_id' => $user->id, 'book_id' => $books[0]->id]);

        $this->post(route('favorites.toggle', $books[1]), ['page' => 2])
            ->assertRedirect($firstPage)
            ->assertSessionHas('success', 'お気に入りを解除しました。');
        $this->assertSame(10, $user->favoriteBooks()->count());
    }

    public function test_removing_the_last_favorite_displays_the_empty_first_page(): void
    {
        $this->withoutVite();
        $user = User::factory()->create();
        $book = $this->createBook($user, 1);
        $user->favoriteBooks()->attach($book);
        $firstPage = route('favorites.index', ['page' => 1]);

        $this->actingAs($user)->post(route('favorites.toggle', $book), ['page' => 1])
            ->assertRedirect($firstPage);

        $this->get($firstPage)->assertOk()
            ->assertSeeText('お気に入りを解除しました。')
            ->assertSeeText('お気に入りに登録された書籍はありません。');
    }

    private function createBook(User $owner, int $number): Book
    {
        return $owner->books()->create([
            'title' => sprintf('お気に入り一覧の書籍 %02d', $number),
            'author' => 'テスト著者',
            'isbn' => (string) (9980000000300 + $number),
            'published_date' => '2025-01-01',
            'created_at' => sprintf('2026-01-%02d 09:00:00', $number),
        ]);
    }
}
