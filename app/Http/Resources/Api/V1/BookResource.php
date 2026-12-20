<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Genre;
use App\Models\Review;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BookResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $data = [
            'id' => $this->id,
            'title' => $this->title,
            'author' => $this->author,
            'isbn' => $this->isbn,
            'published_date' => $this->published_date->format('Y-m-d'),
            'image_url' => $this->image_url,
            'genres' => $this->genres->map(fn (Genre $genre): array => [
                'id' => $genre->id,
                'name' => $genre->name,
            ])->all(),
            'average_rating' => $this->reviews_avg_rating === null
                ? null
                : round((float) $this->reviews_avg_rating, 2),
            'reviews_count' => (int) $this->reviews_count,
        ];

        if ($this->resource->relationLoaded('reviews')) {
            $data['description'] = $this->description;
            $data['reviews'] = $this->reviews->map(fn (Review $review): array => [
                'id' => $review->id,
                'user' => ['name' => $review->user->name],
                'rating' => $review->rating,
                'comment' => $review->comment,
                'created_at' => $review->created_at?->toIso8601String(),
            ])->all();
        }

        return $data;
    }
}
