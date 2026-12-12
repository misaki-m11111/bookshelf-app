<?php

namespace App\Http\Controllers;

use App\Models\Genre;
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
}
