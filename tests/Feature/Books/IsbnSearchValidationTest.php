<?php

namespace Tests\Feature\Books;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Tests\DatabaseTestCase;

class IsbnSearchValidationTest extends DatabaseTestCase
{
    use DatabaseTransactions;

    public function test_guests_receive_401_without_contacting_google(): void
    {
        Http::fake();

        $this->getJson(route('books.isbn.search', ['isbn' => '0012345678901']))
            ->assertUnauthorized();

        Http::assertNothingSent();
    }

    public function test_invalid_isbn_returns_a_japanese_error_without_contacting_google(): void
    {
        Http::fake();
        $user = User::factory()->create();

        foreach (['123456789012', '001-2345678901', '００１２３４５６７８９０１'] as $isbn) {
            $this->actingAs($user)->getJson(route('books.isbn.search', ['isbn' => $isbn]))
                ->assertUnprocessable()
                ->assertJsonPath('message', 'ISBNはハイフンなしの半角数字13桁で入力してください。');
        }

        Http::assertNothingSent();
    }
}
