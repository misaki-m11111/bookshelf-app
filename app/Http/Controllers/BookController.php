<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBookRequest;
use App\Models\Book;
use App\Models\Genre;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BookController extends Controller
{
    public function index(): View
    {
        $books = Book::query()
            ->with('genres')
            ->withAvg('reviews', 'rating')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(10);

        return view('books.index', ['books' => $books]);
    }

    public function create(): View
    {
        $genres = Genre::query()->orderBy('created_at')->orderBy('id')->get();

        return view('books.create', ['genres' => $genres]);
    }

    public function store(StoreBookRequest $request): RedirectResponse
    {
        $attributes = $request->safe()->except('genres');
        $genreIds = $request->validated('genres');
        $owner = $request->user();

        try {
            $book = DB::transaction(function () use ($attributes, $genreIds, $owner): Book {
                $book = $owner->books()->create($attributes);
                $book->genres()->sync($genreIds);

                return $book;
            });
        } catch (UniqueConstraintViolationException $exception) {
            if (! $this->isDuplicateIsbn($exception)) {
                throw $exception;
            }

            throw ValidationException::withMessages(['isbn' => $request->messages()['isbn.unique']])
                ->redirectTo(route('books.create'));
        }

        return redirect()->route('books.show', $book)->with('success', '書籍を登録しました。');
    }

    public function show(Book $book): View
    {
        $book->load([
            'genres',
            'reviews' => fn ($reviews) => $reviews
                ->with('user')
                ->withCount('likedByUsers')
                ->orderByDesc('created_at')
                ->orderByDesc('id'),
        ]);

        return view('books.show', ['book' => $book]);
    }

    private function isDuplicateIsbn(UniqueConstraintViolationException $exception): bool
    {
        $driverMessage = $exception->errorInfo[2] ?? '';

        return str_ends_with($driverMessage, " for key 'books_isbn_unique'")
            || str_ends_with($driverMessage, " for key 'books.books_isbn_unique'");
    }
}
