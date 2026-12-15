<?php

namespace App\Http\Controllers;

use App\Models\Review;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ReviewLikeController extends Controller
{
    public function toggle(Request $request, Review $review): RedirectResponse
    {
        $changes = $review->likedByUsers()->toggle($request->user()->id);

        $message = $changes['attached'] !== []
            ? 'いいねしました。'
            : 'いいねを解除しました。';

        return redirect()->route('books.show', $review->book_id)
            ->with('success', $message);
    }
}
