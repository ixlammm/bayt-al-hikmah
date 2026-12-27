<?php

namespace App\Support;

use App\Models\Book;
use App\Models\BookImage;

/**
 * The seller-facing shape of a book. The store book endpoints and the
 * Telegram import both return exactly this payload.
 */
class BookPresenter
{
    /** @return array<string, mixed> */
    public function payload(Book $book): array
    {
        return [
            'id' => $book->id,
            'title' => $book->title,
            'category' => $book->category ? [
                'id' => $book->category->id,
                'name' => $book->category->name,
                'slug' => $book->category->slug,
            ] : null,
            'authors' => $book->authors->pluck('name')->all(),
            'volumes_count' => $book->volumes_count,
            'paper_quality' => $book->paper_quality,
            'verifier' => $book->verifier,
            'publisher' => $book->publisher,
            'details' => $book->details,
            'price' => $book->price,
            'quantity' => $book->quantity,
            'status' => $book->status,
            'review_message' => $book->review_message,
            'reviewed_at' => $book->reviewed_at?->toIso8601String(),
            'cover' => Media::url($book->images->first()?->path),
            'cover_blur' => $book->coverBlur(),
            'images' => $book->images
                ->map(fn (BookImage $image) => [
                    'id' => $image->id,
                    'url' => Media::url($image->path),
                ])
                ->all(),
            'created_at' => $book->created_at?->toIso8601String(),
        ];
    }
}
