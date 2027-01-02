<?php

namespace Tests\Feature\Books;

use App\Models\Book;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\DatabaseTestCase;

class IsbnSearchTest extends DatabaseTestCase
{
    use DatabaseTransactions;

    private const ISBN = '9784101010014';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.google_books.api_key' => 'dummy-test-key']);
        Http::preventStrayRequests();
    }

    public function test_first_matching_isbn_is_selected_and_search_does_not_save_a_book(): void
    {
        $before = Book::count();
        Http::fake(['https://www.googleapis.com/books/v1/volumes*' => Http::response([
            'totalItems' => 3,
            'items' => [
                $this->volume('9780000000001', ['title' => '不一致']),
                $this->volume(self::ISBN, [
                    'title' => '一致した書籍',
                    'authors' => ['著者一', '著者二'],
                    'publishedDate' => '2024-02-29',
                    'description' => '<p>第一段落<br>次の行</p><p>第二段落 &amp; 補足</p>',
                    'imageLinks' => ['thumbnail' => 'https://example.test/cover.jpg'],
                ]),
                $this->volume(self::ISBN, ['title' => '後の候補']),
            ],
        ])]);

        $this->search()->assertOk()
            ->assertJsonPath('title', '一致した書籍')
            ->assertJsonPath('author', '著者一、著者二')
            ->assertJsonPath('published_date', '2024-02-29')
            ->assertJsonPath('description', "第一段落\n次の行\n第二段落 & 補足\n")
            ->assertJsonPath('image_url', 'https://example.test/cover.jpg');

        $this->assertSame($before, Book::count());
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request->method() === 'GET'
            && $request->hasHeader('x-goog-api-key', 'dummy-test-key')
            && $request['q'] === 'isbn:'.self::ISBN
        );
    }

    public function test_missing_fields_are_returned_as_null(): void
    {
        $this->fakeItems([$this->volume(self::ISBN)]);

        $this->search()->assertOk()->assertExactJson([
            'title' => null,
            'author' => null,
            'published_date' => null,
            'description' => null,
            'image_url' => null,
        ]);
    }

    public function test_incomplete_or_invalid_dates_are_not_returned(): void
    {
        $sequence = Http::sequence();
        foreach (['2024', '2024-02', '2025-02-29', '0999-12-31'] as $date) {
            $sequence->push(['totalItems' => 1, 'items' => [$this->volume(self::ISBN, ['publishedDate' => $date])]]);
        }
        Http::fake(['https://www.googleapis.com/books/v1/volumes*' => $sequence]);

        for ($i = 0; $i < 4; $i++) {
            $this->search()->assertOk()->assertJsonPath('published_date', null);
        }
        Http::assertSentCount(4);
    }

    public function test_no_matching_isbn_or_missing_isbn_13_returns_404(): void
    {
        $sequence = Http::sequence();
        foreach ([[], [$this->volume('9780000000001')], [['volumeInfo' => [
            'industryIdentifiers' => [['type' => 'ISBN_10', 'identifier' => '4101010013']],
        ]]]] as $items) {
            $sequence->push(['totalItems' => count($items), 'items' => $items]);
        }
        Http::fake(['https://www.googleapis.com/books/v1/volumes*' => $sequence]);

        for ($i = 0; $i < 3; $i++) {
            $this->search()->assertNotFound()
                ->assertJsonPath('message', '今回の検索結果に、一致するISBNの書籍が見つかりませんでした。');
        }
        Http::assertSentCount(3);
    }

    public function test_zero_results_without_items_returns_404(): void
    {
        Http::fake(['https://www.googleapis.com/books/v1/volumes*' => Http::response(['totalItems' => 0])]);
        $this->search()->assertNotFound();
    }

    public function test_google_errors_and_malformed_responses_return_502(): void
    {
        Http::fake(['https://www.googleapis.com/books/v1/volumes*' => Http::sequence()
            ->push(['error' => 'external detail'], 403)
            ->push('invalid json', 200)
            ->push(['totalItems' => 1, 'items' => 'invalid'])]);

        for ($i = 0; $i < 3; $i++) {
            $this->search()->assertStatus(502)
                ->assertJsonPath('message', '書籍情報を取得できませんでした。時間をおいて再度お試しください。')
                ->assertDontSee('external detail');
        }
        Http::assertSentCount(3);
    }

    public function test_connection_failure_returns_503(): void
    {
        Http::fake(['https://www.googleapis.com/books/v1/volumes*' => function () {
            throw new ConnectionException('simulated timeout');
        }]);

        $this->search()->assertStatus(503)
            ->assertJsonPath('message', '書籍情報を取得できませんでした。時間をおいて再度お試しください。')
            ->assertDontSee('simulated timeout');
    }

    public function test_missing_key_returns_503_without_contacting_google(): void
    {
        config(['services.google_books.api_key' => null]);
        Http::fake();

        $this->search()->assertStatus(503);
        Http::assertNothingSent();
    }

    private function search(): TestResponse
    {
        return $this->actingAs(User::factory()->create())
            ->getJson(route('books.isbn.search', ['isbn' => self::ISBN]));
    }

    private function fakeItems(array $items): void
    {
        Http::fake(['https://www.googleapis.com/books/v1/volumes*' => Http::response([
            'totalItems' => count($items),
            'items' => $items,
        ])]);
    }

    private function volume(string $isbn, array $info = []): array
    {
        return ['volumeInfo' => $info + [
            'industryIdentifiers' => [['type' => 'ISBN_13', 'identifier' => $isbn]],
        ]];
    }
}
