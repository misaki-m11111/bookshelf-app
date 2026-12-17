<?php

namespace Tests\Feature\Favorites;

use App\Models\Book;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\DatabaseTestCase;

class FavoriteToggleTest extends DatabaseTestCase
{
    use DatabaseTransactions;

    public function test_detail_toggle_adds_removes_and_readds_only_the_current_users_favorite(): void
    {
        $this->withoutVite();
        $owner = User::factory()->create();
        $book = $this->createBook($owner);
        $owner->favoriteBooks()->attach($book);
        $user = User::factory()->create();
        $url = route('favorites.toggle', $book);
        $detail = route('books.show', $book);
        $pair = ['user_id' => $user->id, 'book_id' => $book->id];

        $this->actingAs($user)->post($url)
            ->assertRedirect($detail)
            ->assertSessionHas('success', 'お気に入りに追加しました。');
        $this->assertDatabaseHas('favorites', $pair);
        $this->get($detail)->assertOk()->assertSee('title="お気に入りから削除"', false);

        $this->post($url)
            ->assertRedirect($detail)
            ->assertSessionHas('success', 'お気に入りを解除しました。');
        $this->assertDatabaseMissing('favorites', $pair);
        $this->get($detail)->assertOk()->assertSee('title="お気に入りに追加"', false);

        $this->post($url)->assertRedirect($detail);
        $this->assertSame(1, $user->favoriteBooks()->whereKey($book->id)->count());
        $this->assertDatabaseHas('favorites', ['user_id' => $owner->id, 'book_id' => $book->id]);
    }

    public function test_guests_are_redirected_to_login_for_the_list_and_toggle(): void
    {
        $book = $this->createBook(User::factory()->create());

        $this->get(route('favorites.index'))->assertRedirect(route('login'));
        $this->post(route('favorites.toggle', $book))->assertRedirect(route('login'));
        $this->assertDatabaseMissing('favorites', ['book_id' => $book->id]);
    }

    public function test_toggling_a_missing_book_returns_not_found(): void
    {
        $missingId = (int) Book::query()->max('id') + 1;

        $this->actingAs(User::factory()->create())
            ->post(route('favorites.toggle', $missingId))
            ->assertNotFound();
    }

    public function test_an_invalid_page_does_not_toggle_the_favorite(): void
    {
        $user = User::factory()->create();
        $book = $this->createBook($user);
        $user->favoriteBooks()->attach($book);
        $list = route('favorites.index');

        $this->actingAs($user)->from($list)->post(route('favorites.toggle', $book), ['page' => 0])
            ->assertRedirect($list)
            ->assertSessionHasErrors(['page' => 'ページ番号は1以上で指定してください。']);

        $this->assertDatabaseHas('favorites', ['user_id' => $user->id, 'book_id' => $book->id]);
    }

    private function createBook(User $owner): Book
    {
        return $owner->books()->create([
            'title' => 'お気に入り操作テスト書籍',
            'author' => 'テスト著者',
            'isbn' => '9980000000201',
            'published_date' => '2025-01-01',
        ]);
    }
}
