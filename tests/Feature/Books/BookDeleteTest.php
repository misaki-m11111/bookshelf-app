<?php

namespace Tests\Feature\Books;

use App\Models\Book;
use App\Models\Genre;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\DatabaseTestCase;

class BookDeleteTest extends DatabaseTestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_only_the_owner_sees_the_delete_form_with_confirmation_and_method(): void
    {
        $owner = User::factory()->create();
        $book = $this->createBook($owner, '削除テスト書籍', '0012345678903');
        $formAction = 'action="'.route('books.destroy', $book).'"';
        $detailUrl = route('books.show', $book);

        $this->get($detailUrl)->assertOk()->assertDontSee($formAction, false);
        $this->actingAs(User::factory()->create())->get($detailUrl)
            ->assertOk()->assertDontSee($formAction, false);
        $this->actingAs($owner)->get($detailUrl)
            ->assertOk()
            ->assertSee($formAction, false)
            ->assertSee('name="_method" value="DELETE"', false)
            ->assertSee('name="_token"', false)
            ->assertSee("onsubmit=\"return confirm('本当に削除しますか？')\"", false);
    }

    public function test_guests_are_sent_to_login_and_the_book_remains(): void
    {
        $owner = User::factory()->create();
        $book = $this->createBook($owner, 'ゲスト削除テスト書籍', '0012345678903');

        $this->delete(route('books.destroy', $book))->assertRedirect(route('login'));
        $this->post(route('login.store'), ['email' => $owner->email, 'password' => 'password'])
            ->assertRedirect(route('books.index'));

        $this->assertModelExists($book);
    }

    public function test_non_owners_get_403_and_the_book_and_its_links_remain(): void
    {
        $book = $this->createBook(User::factory()->create(), '他人の削除テスト書籍', '0012345678903');
        $genre = Genre::create(['name' => '削除拒否テストジャンル']);
        $book->genres()->attach($genre);

        $this->actingAs(User::factory()->create())->delete(route('books.destroy', $book))
            ->assertForbidden();

        $this->assertModelExists($book);
        $this->assertDatabaseHas('book_genre', ['book_id' => $book->id, 'genre_id' => $genre->id]);
    }

    public function test_deleting_a_missing_book_returns_404(): void
    {
        $missingId = (int) Book::query()->max('id') + 1;

        $this->actingAs(User::factory()->create())
            ->delete(route('books.destroy', $missingId))->assertNotFound();
    }

    public function test_the_owner_can_delete_the_book_and_only_its_related_data(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $book = $this->createBook($owner, '削除対象の書籍', '0012345678903');
        $retainedBook = $this->createBook($owner, '削除対象外の書籍', '0012345678904');
        $genre = Genre::create(['name' => '共有するテストジャンル']);
        $book->genres()->attach($genre);
        $retainedBook->genres()->attach($genre);
        $book->favoritedByUsers()->attach([$owner->id, $otherUser->id]);
        $retainedBook->favoritedByUsers()->attach($otherUser);

        $ownerReview = $book->reviews()->create(['user_id' => $owner->id, 'rating' => 3, 'comment' => '登録者のレビュー']);
        $otherReview = $book->reviews()->create(['user_id' => $otherUser->id, 'rating' => 4, 'comment' => '他人のレビュー']);
        $retainedReview = $retainedBook->reviews()->create(['user_id' => $otherUser->id, 'rating' => 5, 'comment' => '削除対象外のレビュー']);
        $ownerReview->likedByUsers()->attach($otherUser);
        $otherReview->likedByUsers()->attach([$owner->id, $otherUser->id]);
        $retainedReview->likedByUsers()->attach($otherUser);

        $this->actingAs($owner)->post(route('books.destroy', $book), ['_method' => 'DELETE'])
            ->assertRedirect(route('books.index'))
            ->assertSessionHas('success', '書籍を削除しました。');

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

        $this->get(route('books.index'))->assertOk()
            ->assertSeeText('書籍を削除しました。')
            ->assertSeeText($retainedBook->title)
            ->assertDontSeeText($book->title);
        $this->get(route('books.show', $book))->assertNotFound();
        $this->delete(route('books.destroy', $book))->assertNotFound();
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
