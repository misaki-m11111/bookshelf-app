<?php

namespace Tests\Feature\Genres;

use App\Models\Genre;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\DatabaseTestCase;

class GenreIndexTest extends DatabaseTestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get('/genres')->assertRedirect(route('login'));
    }

    public function test_signed_in_users_see_the_empty_list_and_the_registration_link(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('genres.index'))
            ->assertOk()
            ->assertViewIs('genres.index')
            ->assertSeeText('ジャンルが登録されていません。')
            ->assertSeeText('ジャンルを登録')
            ->assertSee('href="'.route('genres.create').'"', false);
    }

    public function test_genres_show_their_book_counts_in_creation_time_then_id_order(): void
    {
        $user = User::factory()->create();
        $newest = $this->createGenre('一覧テスト最新', '2026-01-03 10:00:00');
        $oldest = $this->createGenre('一覧テスト最古', '2026-01-01 10:00:00');
        $sameDate = $this->createGenre('一覧テスト同日時', '2026-01-01 10:00:00');

        foreach ([1, 2] as $number) {
            $book = $user->books()->create([
                'title' => 'ジャンル一覧テスト書籍'.$number,
                'author' => '一覧テスト著者',
                'isbn' => sprintf('998000000%04d', $number),
                'published_date' => '2025-01-01',
            ]);
            $book->genres()->attach($number === 1 ? [$oldest->id, $sameDate->id] : [$oldest->id]);
        }

        $this->actingAs($user)
            ->get(route('genres.index'))
            ->assertOk()
            ->assertSeeTextInOrder([
                $oldest->name, '2冊',
                $sameDate->name, '1冊',
                $newest->name, '0冊',
            ])
            ->assertSee('href="'.route('genres.edit', $oldest).'"', false)
            ->assertSee('action="'.route('genres.destroy', $oldest).'"', false);
    }

    private function createGenre(string $name, string $createdAt): Genre
    {
        $genre = new Genre(['name' => $name]);
        $genre->created_at = $createdAt;
        $genre->save();

        return $genre;
    }
}
