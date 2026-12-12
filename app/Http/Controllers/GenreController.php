<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreGenreRequest;
use App\Models\Genre;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class GenreController extends Controller
{
    public function index(): View
    {
        $genres = Genre::query()
            ->withCount('books')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        return view('genres.index', ['genres' => $genres]);
    }

    public function create(): View
    {
        return view('genres.create');
    }

    public function store(StoreGenreRequest $request): RedirectResponse
    {
        try {
            Genre::create($request->validated());
        } catch (UniqueConstraintViolationException $exception) {
            $driverMessage = $exception->errorInfo[2] ?? '';

            if (! str_ends_with($driverMessage, " for key 'genres_name_unique'")
                && ! str_ends_with($driverMessage, " for key 'genres.genres_name_unique'")) {
                throw $exception;
            }

            throw ValidationException::withMessages(['name' => $request->messages()['name.unique']])
                ->redirectTo(route('genres.create'));
        }

        return redirect()->route('genres.index')->with('success', 'ジャンルを登録しました。');
    }

    public function show(Genre $genre): View
    {
        $books = $genre->books()
            ->with('genres')
            ->orderByDesc('books.created_at')
            ->orderByDesc('books.id')
            ->paginate(10);

        return view('genres.show', ['genre' => $genre, 'books' => $books]);
    }
}
