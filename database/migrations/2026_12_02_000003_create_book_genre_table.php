<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('book_genre', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';

            $table->id();
            $table->foreignId('book_id')->constrained('books')->cascadeOnDelete()->restrictOnUpdate();
            $table->foreignId('genre_id')->constrained('genres')->restrictOnDelete()->restrictOnUpdate();
            $table->unique(['book_id', 'genre_id']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('book_genre');
    }
};
