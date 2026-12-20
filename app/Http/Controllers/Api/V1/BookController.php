<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\IndexBookRequest;
use App\Http\Resources\Api\V1\BookResource;
use App\Models\Book;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Pagination\LengthAwarePaginator;

class BookController extends Controller
{
    public function index(IndexBookRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $page = (int) ($filters['page'] ?? 1);
        $perPage = (int) ($filters['per_page'] ?? 20);

        $query = Book::query()
            ->with('genres')
            ->withAvg('reviews', 'rating')
            ->withCount('reviews')
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if (isset($filters['keyword'])) {
            $pattern = '%'.strtr($filters['keyword'], ['!' => '!!', '%' => '!%', '_' => '!_']).'%';

            $query->where(function (Builder $books) use ($pattern): void {
                $books->whereRaw("title LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("author LIKE ? ESCAPE '!'", [$pattern]);
            });
        }

        if (isset($filters['genre'])) {
            $query->whereHas('genres', function (Builder $genres) use ($filters): void {
                $genres->where('genres.id', $filters['genre']);
            });
        }

        $total = $query->count();
        $books = collect();

        if ($page <= ceil($total / $perPage)) {
            $books = $query->forPage($page, $perPage)->get();
        }

        $paginator = new LengthAwarePaginator($books, $total, $perPage, $page, [
            'path' => $request->url(),
        ]);

        $paginator->appends($filters);

        return response()->json([
            'data' => BookResource::collection($books)->resolve($request),
            'links' => [
                'first' => $paginator->url(1),
                'last' => $paginator->url($paginator->lastPage()),
                'prev' => $paginator->previousPageUrl(),
                'next' => $paginator->nextPageUrl(),
            ],
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function show(Book $book): BookResource
    {
        $book->load([
            'genres',
            'reviews' => fn ($reviews) => $reviews
                ->with('user')
                ->orderByDesc('created_at')
                ->orderByDesc('id'),
        ]);

        $book->loadAvg('reviews', 'rating');
        $book->loadCount('reviews');

        return new BookResource($book);
    }
}
