<?php

namespace App\Http\Controllers;

use App\Http\Requests\ToggleFavoriteRequest;
use App\Models\Book;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FavoriteController extends Controller
{
    private const PER_PAGE = 10;

    public function toggle(ToggleFavoriteRequest $request, Book $book): RedirectResponse
    {
        $favorites = $request->user()->favoriteBooks();
        $page = $request->validated('page');

        if ($page === null) {
            $changes = $favorites->toggle($book->id);

            $message = $changes['attached'] !== []
                ? 'お気に入りに追加しました。'
                : 'お気に入りを解除しました。';

            return redirect()->route('books.show', $book)
                ->with('success', $message);
        }

        $removed = $favorites->detach($book->id);
        $lastPage = max(1, (int) ceil($favorites->count() / self::PER_PAGE));

        $response = redirect()->route('favorites.index', [
            'page' => min((int) $page, $lastPage),
        ]);

        if ($removed > 0) {
            $response->with('success', 'お気に入りを解除しました。');
        }

        return $response;
    }

    public function index(Request $request): View
    {
        $books = $request->user()->favoriteBooks()
            ->orderByPivot('created_at', 'desc')
            ->orderByPivot('id', 'desc')
            ->paginate(self::PER_PAGE);

        return view('favorites.index', ['books' => $books]);
    }
}
