<?php

namespace Tests\Feature\Reviews;

use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\DatabaseTestCase;

class ReviewUpdateTest extends DatabaseTestCase
{
    use DatabaseTransactions;

    public function test_reviewer_can_open_the_prefilled_form_and_update_the_review(): void
    {
        $this->withoutVite();

        $review = $this->createReview();
        $this->actingAs($review->user);

        $this->get(route('books.show', $review->book))
            ->assertOk()
            ->assertSee('href="'.route('reviews.edit', $review).'"', false);

        $this->get(route('reviews.edit', $review))
            ->assertOk()
            ->assertViewIs('reviews.edit')
            ->assertSeeText($review->book->title)
            ->assertSee('name="rating" value="4" class="sr-only peer" checked', false)
            ->assertSeeText('元の感想')
            ->assertSee('href="'.route('books.show', $review->book).'"', false);

        $this->put(route('reviews.update', $review), [
            'rating' => '5',
            'comment' => '更新後の感想',
            'user_id' => $review->book->user_id,
            'book_id' => $review->book_id + 1,
        ])->assertRedirect(route('books.show', $review->book))
            ->assertSessionHas('success', 'レビューを更新しました。');

        $this->assertDatabaseHas('reviews', [
            'id' => $review->id,
            'book_id' => $review->book_id,
            'user_id' => $review->user_id,
            'rating' => 5,
            'comment' => '更新後の感想',
        ]);

        $this->get(route('books.show', $review->book))
            ->assertOk()
            ->assertSeeText('更新後の感想')
            ->assertSeeText('★★★★★')
            ->assertDontSeeText('元の感想');
    }

    public function test_invalid_update_returns_to_edit_with_japanese_errors_and_old_input(): void
    {
        $this->withoutVite();

        $review = $this->createReview();
        $comment = str_repeat('感', 10001);

        $this->actingAs($review->user)
            ->put(route('reviews.update', $review), ['rating' => '2.5', 'comment' => $comment])
            ->assertRedirect(route('reviews.edit', $review))
            ->assertSessionHasErrors([
                'rating' => '評価は整数で入力してください。',
                'comment' => 'コメントは10,000文字以内で入力してください。',
            ])
            ->assertSessionHasInput('rating', '2.5')
            ->assertSessionHasInput('comment', $comment);

        $this->put(route('reviews.update', $review), [])
            ->assertRedirect(route('reviews.edit', $review))
            ->assertSessionHasErrors([
                'rating' => '評価を選択してください。',
                'comment' => 'コメントを入力してください。',
            ]);

        $this->put(route('reviews.update', $review), ['rating' => '6', 'comment' => '入力中の感想'])
            ->assertRedirect(route('reviews.edit', $review))
            ->assertSessionHasErrors(['rating' => '評価は1から5の範囲で選択してください。']);

        $this->get(route('reviews.edit', $review))
            ->assertOk()
            ->assertSeeText('評価は1から5の範囲で選択してください。')
            ->assertSeeText('入力中の感想');

        $this->assertDatabaseHas('reviews', ['id' => $review->id, 'rating' => 4, 'comment' => '元の感想']);
    }

    public function test_array_comment_returns_to_edit_with_an_empty_comment_field(): void
    {
        $this->withoutVite();

        $review = $this->createReview();

        $this->actingAs($review->user)
            ->followingRedirects()
            ->put(route('reviews.update', $review), [
                'rating' => '5',
                'comment' => ['配列の感想'],
            ])
            ->assertOk()
            ->assertViewIs('reviews.edit')
            ->assertSeeText('コメントは文字列で入力してください。')
            ->assertDontSeeText('配列の感想')
            ->assertDontSeeText('元の感想')
            ->assertSee('></textarea>', false);

        $this->assertDatabaseHas('reviews', ['id' => $review->id, 'rating' => 4, 'comment' => '元の感想']);
    }

    public function test_book_owner_cannot_edit_or_update_another_users_review(): void
    {
        $review = $this->createReview();
        $this->actingAs($review->book->user);

        $this->get(route('reviews.edit', $review))->assertForbidden();
        $this->put(route('reviews.update', $review), ['rating' => '5', 'comment' => '別の利用者の感想'])
            ->assertForbidden();
        $this->put(route('reviews.update', $review), [])->assertForbidden();

        $this->assertDatabaseHas('reviews', ['id' => $review->id, 'rating' => 4, 'comment' => '元の感想']);
    }

    public function test_guests_are_redirected_to_login_for_edit_and_update(): void
    {
        $review = $this->createReview();

        $this->get(route('reviews.edit', $review))->assertRedirect(route('login'));
        $this->put(route('reviews.update', $review), ['rating' => '5', 'comment' => 'ゲストの感想'])
            ->assertRedirect(route('login'));

        $this->assertDatabaseHas('reviews', ['id' => $review->id, 'rating' => 4, 'comment' => '元の感想']);
    }

    public function test_editing_or_updating_a_missing_review_returns_not_found(): void
    {
        $missingId = (int) Review::query()->max('id') + 1;
        $this->actingAs(User::factory()->create());

        $this->get(route('reviews.edit', $missingId))->assertNotFound();
        $this->put(route('reviews.update', $missingId), ['rating' => '5', 'comment' => '感想'])
            ->assertNotFound();
    }

    private function createReview(): Review
    {
        $bookOwner = User::factory()->create();
        $reviewer = User::factory()->create();
        $book = $bookOwner->books()->create([
            'title' => 'レビュー編集テスト書籍',
            'author' => 'テスト著者',
            'isbn' => '9980000000003',
            'published_date' => '2025-01-01',
        ]);

        return $reviewer->reviews()->create([
            'book_id' => $book->id,
            'rating' => 4,
            'comment' => '元の感想',
        ]);
    }
}
