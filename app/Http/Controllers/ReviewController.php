<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreReviewRequest;
use App\Models\Book;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

class ReviewController extends Controller
{
    public function store(StoreReviewRequest $request, Book $book): RedirectResponse
    {
        try {
            $request->user()->reviews()->create([
                ...$request->validated(),
                'book_id' => $book->id,
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            $driverMessage = $exception->errorInfo[2] ?? '';

            if (! str_ends_with($driverMessage, " for key 'reviews_user_id_book_id_unique'")
                && ! str_ends_with($driverMessage, " for key 'reviews.reviews_user_id_book_id_unique'")) {
                throw $exception;
            }

            throw ValidationException::withMessages(['review' => StoreReviewRequest::DUPLICATE_MESSAGE])
                ->redirectTo(route('books.show', $book));
        }

        return redirect()->route('books.show', $book)->with('success', 'レビューを投稿しました。');
    }
}
