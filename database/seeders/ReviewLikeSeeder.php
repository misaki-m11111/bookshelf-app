<?php

namespace Database\Seeders;

use App\Models\Book;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Seeder;

class ReviewLikeSeeder extends Seeder
{
    public function run(): void
    {
        $userIds = User::whereIn('email', array_keys(UserSeeder::USERS))->orderBy('id')->pluck('id');
        $bookIds = Book::whereIn('isbn', array_column(BookSeeder::BOOKS, 0))->pluck('id');
        $reviews = Review::whereIn('book_id', $bookIds)->whereIn('user_id', $userIds)->orderBy('id')->get();

        foreach ($reviews as $index => $review) {
            $candidateIds = $userIds->reject(fn ($userId) => (string) $userId === (string) $review->user_id);
            $likerIds = $candidateIds->take($index % 4);

            $review->likedByUsers()->syncWithoutDetaching($likerIds->all());
        }
    }
}
