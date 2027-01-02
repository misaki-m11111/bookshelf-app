<?php

namespace Tests\Feature\Books;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\DatabaseTestCase;

class IsbnSearchScreenTest extends DatabaseTestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_authenticated_user_sees_isbn_search_on_book_registration(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('books.create'))
            ->assertOk()
            ->assertSee('id="isbn-search"', false)
            ->assertSee('id="isbn-search-button"', false);
    }

    public function test_owner_does_not_see_isbn_search_on_book_edit(): void
    {
        $user = User::factory()->create();
        $book = $user->books()->create([
            'title' => '編集対象の書籍',
            'author' => '著者',
            'isbn' => '0012345678902',
            'published_date' => '2025-06-09',
        ]);

        $this->actingAs($user)->get(route('books.edit', $book))
            ->assertOk()
            ->assertDontSee('id="isbn-search"', false)
            ->assertDontSee('id="isbn-search-button"', false);
    }
}
