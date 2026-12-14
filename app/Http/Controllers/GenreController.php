<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreGenreRequest;
use App\Http\Requests\UpdateGenreRequest;
use App\Models\Genre;
use Illuminate\Database\QueryException;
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
            if (! $this->isDuplicateGenreName($exception)) {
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

    public function edit(Genre $genre): View
    {
        return view('genres.edit', ['genre' => $genre]);
    }

    public function update(UpdateGenreRequest $request, Genre $genre): RedirectResponse
    {
        try {
            $genre->update($request->validated());
        } catch (UniqueConstraintViolationException $exception) {
            if (! $this->isDuplicateGenreName($exception)) {
                throw $exception;
            }

            throw ValidationException::withMessages(['name' => $request->messages()['name.unique']])
                ->redirectTo(route('genres.edit', $genre));
        }

        return redirect()->route('genres.index')->with('success', 'ジャンルを更新しました。');
    }

    public function destroy(Genre $genre): RedirectResponse
    {
        if (! $genre->books()->exists()) {
            try {
                $genre->delete();

                return redirect()->route('genres.index')->with('success', 'ジャンルを削除しました。');
            } catch (QueryException $exception) {
                $errorInfo = $exception->errorInfo ?? [];

                if (($errorInfo[0] ?? null) !== '23000'
                    || (int) ($errorInfo[1] ?? 0) !== 1451
                    || ! str_contains($errorInfo[2] ?? '', 'CONSTRAINT `book_genre_genre_id_foreign`')) {
                    throw $exception;
                }
            }
        }

        return redirect()->route('genres.index')->with('error', '書籍が紐づいているジャンルは削除できません。');
    }

    private function isDuplicateGenreName(UniqueConstraintViolationException $exception): bool
    {
        $driverMessage = $exception->errorInfo[2] ?? '';

        return str_ends_with($driverMessage, " for key 'genres_name_unique'")
            || str_ends_with($driverMessage, " for key 'genres.genres_name_unique'");
    }
}
