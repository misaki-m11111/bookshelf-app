<?php

namespace Database\Seeders;

use App\Models\Book;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class FavoriteSeeder extends Seeder
{
    public function run(): void
    {
        $isbns = array_column(BookSeeder::BOOKS, 0);
        $bookIds = Book::whereIn('isbn', $isbns)->orderBy('id')->pluck('id');
        if ($bookIds->count() !== count($isbns)) {
            throw new RuntimeException('お気に入り投入には指定された11冊が必要です。');
        }

        $users = User::whereIn('email', array_keys(UserSeeder::USERS))->orderBy('id')->get();

        foreach ($users as $index => $user) {
            $count = 3 + $index % 3;
            $favoriteIds = $bookIds->slice($index, $count)->values()->all();

            $user->favoriteBooks()->syncWithoutDetaching($favoriteIds);
        }
    }
}
