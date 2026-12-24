<?php

use App\Http\Controllers\Api\V1\BookController;
use App\Http\Middleware\ValidateJsonBody;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

Route::get('/v1/books', [BookController::class, 'index'])->name('api.v1.books.index');
Route::get('/v1/books/{book}', [BookController::class, 'show'])
    ->whereNumber('book')
    ->name('api.v1.books.show');
Route::post('/v1/books', [BookController::class, 'store'])
    ->middleware(ValidateJsonBody::class)
    ->name('api.v1.books.store');
Route::put('/v1/books/{book}', [BookController::class, 'update'])
    ->whereNumber('book')
    ->middleware(ValidateJsonBody::class)
    ->name('api.v1.books.update');
Route::delete('/v1/books/{book}', [BookController::class, 'destroy'])
    ->whereNumber('book')
    ->name('api.v1.books.destroy');
