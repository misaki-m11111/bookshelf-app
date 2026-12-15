<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreReviewRequest;
use App\Http\Requests\UpdateReviewRequest;
use App\Models\Book;
use App\Models\Review;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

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

    public function edit(Review $review): View
    {
        $this->authorize('update', $review);

        return view('reviews.edit', ['review' => $review]);
    }

    public function update(UpdateReviewRequest $request, Review $review): RedirectResponse
    {
        $review->update($request->validated());

        return redirect()->route('books.show', $review->book_id)
            ->with('success', 'レビューを更新しました。');
    }

    public function destroy(Review $review): RedirectResponse
    {
        $this->authorize('delete', $review);

        $bookId = $review->book_id;

        DB::transaction(function () use ($review): void {
            $review->delete();
        });

        return redirect()->route('books.show', $bookId)
            ->with('success', 'レビューを削除しました。');
    }
}
