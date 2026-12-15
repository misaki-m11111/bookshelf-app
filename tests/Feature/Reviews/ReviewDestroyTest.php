<?php

namespace Tests\Feature\Reviews;

use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\DatabaseTestCase;

class ReviewDestroyTest extends DatabaseTestCase
{
    use DatabaseTransactions;

    public function test_only_the_reviewer_sees_the_delete_form_with_confirmation(): void
    {
        $this->withoutVite();

        $review = $this->createReview();
        $detailUrl = route('books.show', $review->book);
        $formAction = 'action="'.route('reviews.destroy', $review).'"';

        $this->get($detailUrl)->assertOk()->assertDontSee($formAction, false);
        $this->actingAs($review->book->user)->get($detailUrl)
            ->assertOk()->assertDontSee($formAction, false);
        $this->actingAs($review->user)->get($detailUrl)
            ->assertOk()
            ->assertSee($formAction, false)
            ->assertSee('name="_method" value="DELETE"', false)
            ->assertSee("onsubmit=\"return confirm('本当に削除しますか？')\"", false);
    }

    public function test_the_reviewer_can_delete_the_review_and_all_its_likes(): void
    {
        $this->withoutVite();

        $review = $this->createReview();
        $book = $review->book;
        $bookOwner = $book->user;
        $otherUser = User::factory()->create();
        $review->likedByUsers()->attach([$bookOwner->id, $otherUser->id]);
        $retainedReview = $bookOwner->reviews()->create([
            'book_id' => $book->id,
            'rating' => 5,
            'comment' => '残るレビューの感想',
        ]);
        $retainedReview->likedByUsers()->attach($otherUser);

        $this->actingAs($review->user)
            ->post(route('reviews.destroy', $review), ['_method' => 'DELETE'])
            ->assertRedirect(route('books.show', $book))
            ->assertSessionHas('success', 'レビューを削除しました。');

        $this->assertModelMissing($review);
        $this->assertDatabaseMissing('review_likes', ['review_id' => $review->id]);
        $this->assertModelExists($book);
        $this->assertModelExists($retainedReview);
        $this->assertDatabaseHas('review_likes', ['review_id' => $retainedReview->id, 'user_id' => $otherUser->id]);

        $this->get(route('books.show', $book))
            ->assertOk()
            ->assertSeeText('レビューを削除しました。')
            ->assertSeeText($retainedReview->comment)
            ->assertDontSeeText($review->comment);
    }

    public function test_the_book_owner_cannot_delete_another_users_review_or_its_likes(): void
    {
        $review = $this->createReview();
        $bookOwner = $review->book->user;
        $review->likedByUsers()->attach($bookOwner);

        $this->actingAs($bookOwner)
            ->delete(route('reviews.destroy', $review))
            ->assertForbidden();

        $this->assertModelExists($review);
        $this->assertDatabaseHas('review_likes', ['review_id' => $review->id, 'user_id' => $bookOwner->id]);
    }

    public function test_a_guest_cannot_delete_a_review(): void
    {
        $review = $this->createReview();

        $this->delete(route('reviews.destroy', $review))->assertRedirect(route('login'));

        $this->assertModelExists($review);
    }

    public function test_deleting_a_missing_review_returns_not_found(): void
    {
        $missingId = (int) Review::query()->max('id') + 1;

        $this->actingAs(User::factory()->create())
            ->delete(route('reviews.destroy', $missingId))
            ->assertNotFound();
    }

    private function createReview(): Review
    {
        $bookOwner = User::factory()->create();
        $reviewer = User::factory()->create();
        $book = $bookOwner->books()->create([
            'title' => 'レビュー削除テスト書籍',
            'author' => 'テスト著者',
            'isbn' => '9980000000004',
            'published_date' => '2025-01-01',
        ]);

        return $reviewer->reviews()->create([
            'book_id' => $book->id,
            'rating' => 4,
            'comment' => '削除対象の感想',
        ]);
    }
}
