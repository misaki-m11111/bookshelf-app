<?php

namespace Tests\Feature\Reviews;

use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\DatabaseTestCase;

class ReviewLikeTest extends DatabaseTestCase
{
    use DatabaseTransactions;

    public function test_a_user_can_toggle_likes_on_another_users_review(): void
    {
        $review = $this->createReview();
        $user = User::factory()->create();

        $this->assertLikeCanBeToggled($review, $user);
    }

    public function test_a_user_can_toggle_likes_on_their_own_review(): void
    {
        $review = $this->createReview();

        $this->assertLikeCanBeToggled($review, $review->user);
    }

    public function test_a_guest_can_see_the_count_but_must_log_in_to_like_a_review(): void
    {
        $this->withoutVite();

        $review = $this->createReview();
        $liker = User::factory()->create();
        $review->likedByUsers()->attach($liker);
        $likeUrl = route('reviews.like', $review);

        $this->get(route('books.show', $review->book_id))
            ->assertOk()
            ->assertSeeText('いいね (1)')
            ->assertSee('href="'.route('login').'"', false)
            ->assertDontSee('action="'.$likeUrl.'"', false);

        $this->post($likeUrl)->assertRedirect(route('login'));

        $this->assertSame(1, $review->likedByUsers()->count());
        $this->assertDatabaseHas('review_likes', ['review_id' => $review->id, 'user_id' => $liker->id]);
    }

    public function test_liking_a_missing_review_returns_not_found(): void
    {
        $missingId = (int) Review::query()->max('id') + 1;

        $this->actingAs(User::factory()->create())
            ->post(route('reviews.like', $missingId))
            ->assertNotFound();
    }

    private function assertLikeCanBeToggled(Review $review, User $user): void
    {
        $this->withoutVite();

        $otherLiker = User::factory()->create();
        $review->likedByUsers()->attach($otherLiker);
        $likeUrl = route('reviews.like', $review);
        $detailUrl = route('books.show', $review->book_id);
        $pair = ['review_id' => $review->id, 'user_id' => $user->id];

        $this->actingAs($user)->post($likeUrl)
            ->assertRedirect($detailUrl)
            ->assertSessionHas('success', 'いいねしました。');
        $this->assertDatabaseHas('review_likes', $pair);
        $this->assertSame(2, $review->likedByUsers()->count());
        $this->get($detailUrl)
            ->assertOk()
            ->assertSee('action="'.$likeUrl.'"', false)
            ->assertSeeText('いいね済み (2)');

        $this->post($likeUrl)
            ->assertRedirect($detailUrl)
            ->assertSessionHas('success', 'いいねを解除しました。');
        $this->assertDatabaseMissing('review_likes', $pair);
        $this->assertSame(1, $review->likedByUsers()->count());
        $this->actingAs($user->fresh())->get($detailUrl)
            ->assertOk()
            ->assertSeeText('いいね (1)')
            ->assertDontSeeText('いいね済み');

        $this->post($likeUrl)->assertRedirect($detailUrl);
        $this->assertDatabaseHas('review_likes', $pair);
        $this->assertDatabaseHas('review_likes', ['review_id' => $review->id, 'user_id' => $otherLiker->id]);
        $this->assertSame(2, $review->likedByUsers()->count());
    }

    private function createReview(): Review
    {
        $author = User::factory()->create();
        $book = $author->books()->create([
            'title' => 'レビューいいねテスト書籍',
            'author' => 'テスト著者',
            'isbn' => '9980000000005',
            'published_date' => '2025-01-01',
        ]);

        return $author->reviews()->create([
            'book_id' => $book->id,
            'rating' => 4,
            'comment' => 'いいねの対象となる感想',
        ]);
    }
}
