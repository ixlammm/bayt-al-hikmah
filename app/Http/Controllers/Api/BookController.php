<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Support\PublicBookPresenter;
use Illuminate\Http\JsonResponse;

class BookController extends Controller
{
    public function show(int $book, PublicBookPresenter $presenter): JsonResponse
    {
        $model = Book::query()
            ->published()
            ->with(['library', 'authors', 'images', 'indexNodes', 'category', 'categories'])
            ->findOrFail($book);

        return response()->json(['book' => $presenter->payload($model)]);
    }
}
