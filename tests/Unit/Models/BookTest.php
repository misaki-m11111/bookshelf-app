<?php

namespace Tests\Unit\Models;

use App\Models\Book;
use App\Models\Genre;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Tests\TestCase;

class BookTest extends TestCase
{
    public function test_a_book_belongs_to_its_owner(): void
    {
        $owner = (new Book)->user();

        $this->assertInstanceOf(BelongsTo::class, $owner);
        $this->assertInstanceOf(User::class, $owner->getRelated());
        $this->assertSame('user_id', $owner->getForeignKeyName());
        $this->assertSame('id', $owner->getOwnerKeyName());
    }

    public function test_a_book_has_many_reviews(): void
    {
        $reviews = (new Book)->reviews();

        $this->assertInstanceOf(HasMany::class, $reviews);
        $this->assertInstanceOf(Review::class, $reviews->getRelated());
        $this->assertSame('book_id', $reviews->getForeignKeyName());
        $this->assertSame('id', $reviews->getLocalKeyName());
    }

    public function test_a_book_has_many_genres_through_the_book_genre_table(): void
    {
        $genres = (new Book)->genres();

        $this->assertInstanceOf(BelongsToMany::class, $genres);
        $this->assertInstanceOf(Genre::class, $genres->getRelated());
        $this->assertSame('book_genre', $genres->getTable());
        $this->assertSame('book_id', $genres->getForeignPivotKeyName());
        $this->assertSame('genre_id', $genres->getRelatedPivotKeyName());
    }
}
