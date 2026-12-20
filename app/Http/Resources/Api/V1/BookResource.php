<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Genre;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BookResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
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
    }
}
