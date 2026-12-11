<?php

namespace App\Http\Controllers;

use App\Models\Book;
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
}
