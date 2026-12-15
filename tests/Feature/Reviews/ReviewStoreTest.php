<?php

namespace Tests\Feature\Reviews;

use App\Models\Book;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\DatabaseTestCase;

class ReviewStoreTest extends DatabaseTestCase
{
    use DatabaseTransactions;

    public function test_signed_in_users_can_post_one_review_each_for_the_same_book(): void
    {
        $this->withoutVite();

        $owner = User::factory()->create();
        $reviewer = User::factory()->create();
        $book = $this->createBook($owner);
        $comment = str_repeat('感', 10000);

        $this->actingAs($reviewer)->post(route('reviews.store', $book), [
            'rating' => '5',
            'comment' => $comment,
            'user_id' => $owner->id,
            'book_id' => $book->id + 1,
        ])->assertRedirect(route('books.show', $book))
            ->assertSessionHas('success', 'レビューを投稿しました。');

        $this->assertDatabaseHas('reviews', [
            'book_id' => $book->id,
            'user_id' => $reviewer->id,
            'rating' => 5,
            'comment' => $comment,
        ]);

        $this->actingAs($owner)->post(route('reviews.store', $book), [
            'rating' => '1',
            'comment' => '書籍登録者の感想',
        ])->assertRedirect(route('books.show', $book));

        $this->assertSame(2, $book->reviews()->count());
        $this->get(route('books.show', $book))
            ->assertOk()
            ->assertSeeText('書籍登録者の感想')
            ->assertSeeText('★☆☆☆☆')
            ->assertSeeText('レビューを投稿しました。');
    }

    public function test_duplicate_post_preserves_the_existing_review(): void
    {
        $user = User::factory()->create();
        $book = $this->createBook($user);
        $review = $user->reviews()->create(['book_id' => $book->id, 'rating' => 4, 'comment' => '元の感想']);

        $this->actingAs($user)->post(route('reviews.store', $book), [
            'rating' => '2',
            'comment' => '再投稿した感想',
        ])->assertRedirect(route('books.show', $book))
            ->assertSessionHasErrors(['review' => 'この書籍には既にレビューを投稿しています。'])
            ->assertSessionHasInput('rating', '2')
            ->assertSessionHasInput('comment', '再投稿した感想');

        $this->assertSame(1, $book->reviews()->count());
        $this->assertDatabaseHas('reviews', ['id' => $review->id, 'rating' => 4, 'comment' => '元の感想']);
    }

    public function test_invalid_rating_and_comment_return_japanese_errors(): void
    {
        $this->withoutVite();

        $user = User::factory()->create();
        $book = $this->createBook($user);
        $this->actingAs($user);

        $cases = [
            [[], ['rating' => '評価を選択してください。', 'comment' => 'コメントを入力してください。']],
            [['rating' => '0', 'comment' => ['感想']], ['rating' => '評価は1から5の範囲で選択してください。', 'comment' => 'コメントは文字列で入力してください。']],
            [['rating' => '6', 'comment' => str_repeat('感', 10001)], ['rating' => '評価は1から5の範囲で選択してください。', 'comment' => 'コメントは10,000文字以内で入力してください。']],
            [['rating' => '2.5', 'comment' => '感想'], ['rating' => '評価は整数で入力してください。']],
        ];

        foreach ($cases as [$input, $errors]) {
            $this->post(route('reviews.store', $book), $input)
                ->assertRedirect(route('books.show', $book))
                ->assertSessionHasErrors($errors);
        }

        $this->get(route('books.show', $book))
            ->assertOk()
            ->assertSee('placeholder="この書籍の感想を書いてください">感想</textarea>', false);

        $this->assertDatabaseMissing('reviews', ['book_id' => $book->id]);
    }

    public function test_array_comment_returns_to_book_details_with_an_empty_comment_field(): void
    {
        $this->withoutVite();

        $user = User::factory()->create();
        $book = $this->createBook($user);

        $this->actingAs($user)
            ->followingRedirects()
            ->post(route('reviews.store', $book), [
                'rating' => '4',
                'comment' => ['配列の感想'],
            ])
            ->assertOk()
            ->assertViewIs('books.show')
            ->assertSeeText('コメントは文字列で入力してください。')
            ->assertSee('placeholder="この書籍の感想を書いてください"></textarea>', false);

        $this->assertDatabaseMissing('reviews', ['book_id' => $book->id]);
    }

    public function test_a_guest_cannot_post_a_review(): void
    {
        $book = $this->createBook(User::factory()->create());

        $this->post(route('reviews.store', $book), ['rating' => '4', 'comment' => '感想'])
            ->assertRedirect(route('login'));

        $this->assertDatabaseMissing('reviews', ['book_id' => $book->id]);
    }

    public function test_a_signed_in_user_cannot_post_a_review_for_a_missing_book(): void
    {
        $missingId = (int) Book::query()->max('id') + 1;

        $this->actingAs(User::factory()->create())
            ->post(route('reviews.store', ['book' => $missingId]), ['rating' => '4', 'comment' => '感想'])
            ->assertNotFound();
    }

    private function createBook(User $owner): Book
    {
        return $owner->books()->create([
            'title' => 'レビュー投稿テスト書籍',
            'author' => 'テスト著者',
            'isbn' => '9980000000002',
            'published_date' => '2025-01-01',
        ]);
    }
}
