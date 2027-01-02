<?php

namespace App\Http\Controllers;

use App\Http\Requests\IsbnSearchRequest;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Http;

class IsbnSearchController extends Controller
{
    /**
     * ISBNでGoogle Booksを検索する。
     */
    public function search(IsbnSearchRequest $request): JsonResponse
    {
        $isbn = $request->validated('isbn');
        $apiKey = config('services.google_books.api_key');

        if (! is_string($apiKey) || trim($apiKey) === '') {
            return response()->json([
                'message' => '書籍情報を取得できませんでした。時間をおいて再度お試しください。',
            ], 503);
        }

        try {
            $response = Http::acceptJson()
                ->withHeaders(['x-goog-api-key' => $apiKey])
                ->timeout(10)
                ->get('https://www.googleapis.com/books/v1/volumes', [
                    'q' => 'isbn:'.$isbn,
                ]);
        } catch (ConnectionException $exception) {
            return response()->json([
                'message' => '書籍情報を取得できませんでした。時間をおいて再度お試しください。',
            ], 503);
        }

        if (! $response->successful()) {
            return response()->json([
                'message' => '書籍情報を取得できませんでした。時間をおいて再度お試しください。',
            ], 502);
        }

        return $this->handleBookData($response->json(), $isbn);
    }

    /**
     * 入力したISBN-13と一致する最初の候補を探す。
     *
     * @param  array  $items  Google Booksから返された候補一覧
     * @param  string  $isbn  照合するISBN-13
     * @return array|null 一致した候補。一致しない場合はnull
     */
    private function findMatchingVolume(array $items, string $isbn): ?array
    {
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $identifiers = $item['volumeInfo']['industryIdentifiers'] ?? [];

            if (! is_array($identifiers)) {
                continue;
            }

            foreach ($identifiers as $identifier) {
                if (
                    is_array($identifier)
                    && ($identifier['type'] ?? null) === 'ISBN_13'
                    && ($identifier['identifier'] ?? null) === $isbn
                ) {
                    return $item;
                }
            }
        }

        return null;
    }

    /**
     * 著者名を結合して返す。
     *
     * @param  array  $authors  Google Booksから取得した著者名の一覧
     * @return string|null 結合した著者名。使用できる著者名がなければnull
     */
    private function formatAuthors(array $authors): ?string
    {
        $names = collect($authors)
            ->filter(fn ($author) => is_string($author) && trim($author) !== '')
            ->values();

        if ($names->isEmpty()) {
            return null;
        }

        return $names->implode('、');
    }

    /**
     * 年月日がそろった有効な出版日を返す。
     *
     * @param  string|null  $publishedDate  Google Booksから取得した出版日
     * @return string|null 有効な出版日。使用できない場合はnull
     */
    private function formatPublishedDate(?string $publishedDate): ?string
    {
        if ($publishedDate === null) {
            return null;
        }

        if (! preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $publishedDate, $matches)) {
            return null;
        }

        $year = (int) $matches[1];
        $month = (int) $matches[2];
        $day = (int) $matches[3];

        if ($year < 1000 || ! checkdate($month, $day, $year)) {
            return null;
        }

        return $publishedDate;
    }

    /**
     * 説明文のHTMLタグを除き、通常の文字列にする。
     *
     * @param  string|null  $description  Google Booksから取得した説明文
     * @return string|null 整形した説明文。使用できない場合はnull
     */
    private function formatDescription(?string $description): ?string
    {
        if ($description === null) {
            return null;
        }

        $text = preg_replace('/<br\s*\/?>/i', "\n", $description);
        $text = preg_replace('/<\/(p|div)>/i', "\n", $text);

        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        if (trim($text) === '') {
            return null;
        }

        return $text;
    }

    /**
     * 書籍情報を登録フォーム用の配列に整える。
     *
     * @param  array  $volume  ISBNが一致した書籍情報
     * @return array 登録フォームに反映する値
     */
    private function formatBookData(array $volume): array
    {
        $info = $volume['volumeInfo'] ?? [];

        if (! is_array($info)) {
            $info = [];
        }

        $title = $info['title'] ?? null;
        $authors = $info['authors'] ?? null;
        $publishedDate = $info['publishedDate'] ?? null;
        $description = $info['description'] ?? null;
        $imageUrl = $info['imageLinks']['thumbnail'] ?? null;

        return [
            'title' => is_string($title) && trim($title) !== '' ? $title : null,
            'author' => is_array($authors) ? $this->formatAuthors($authors) : null,
            'published_date' => is_string($publishedDate) ? $this->formatPublishedDate($publishedDate) : null,
            'description' => is_string($description) ? $this->formatDescription($description) : null,
            'image_url' => is_string($imageUrl) && trim($imageUrl) !== '' ? $imageUrl : null,
        ];
    }

    /**
     * ISBNが一致する書籍情報をJSON形式で返す。
     *
     * @param  array  $items  Google Booksから返された候補
     * @param  string  $isbn  検索に使用したISBN
     * @return JsonResponse 書籍情報または見つからなかった旨の応答
     */
    private function bookResponse(array $items, string $isbn): JsonResponse
    {
        $volume = $this->findMatchingVolume($items, $isbn);

        if ($volume === null) {
            return response()->json([
                'message' => '今回の検索結果に、一致するISBNの書籍が見つかりませんでした。',
            ], 404);
        }

        return response()->json($this->formatBookData($volume));
    }

    /**
     * Google Booksの応答を確認し、書籍情報またはエラーを返す。
     *
     * @param  mixed  $data  JSONから変換したGoogle Booksの応答
     * @param  string  $isbn  検索に使用したISBN
     * @return JsonResponse 書籍情報またはエラーの応答
     */
    private function handleBookData(mixed $data, string $isbn): JsonResponse
    {
        if (
            ! is_array($data)
            || ! isset($data['totalItems'])
            || ! is_int($data['totalItems'])
            || $data['totalItems'] < 0
        ) {
            return response()->json([
                'message' => '書籍情報を取得できませんでした。時間をおいて再度お試しください。',
            ], 502);
        }

        if ($data['totalItems'] === 0 && ! isset($data['items'])) {
            return $this->bookResponse([], $isbn);
        }

        if (! isset($data['items']) || ! is_array($data['items'])) {
            return response()->json([
                'message' => '書籍情報を取得できませんでした。時間をおいて再度お試しください。',
            ], 502);
        }

        return $this->bookResponse($data['items'], $isbn);
    }
}
