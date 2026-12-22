<?php

namespace App\Support;

use App\Models\Book;
use App\Models\Category;
use App\Models\Library;

/**
 * The public storefront shape of a published book, shared by category pages,
 * book pages, library pages, search results and the home page.
 */
class PublicBookPresenter
{
    /** @return array<string, mixed> */
    public function payload(Book $book): array
    {
        $book->loadMissing(['library', 'authors', 'images', 'indexNodes', 'category', 'categories']);

        return [
            'id' => $book->id,
            'title' => $book->title,
            'volumes_count' => $book->volumes_count,
            'quantity' => $book->quantity,
            'paper_quality' => $book->paper_quality,
            'verifier' => $book->verifier,
            'publisher' => $book->publisher,
            'details' => $book->details,
            'price' => $book->price,
            'details_html' => RichText::toHtml($book->details),
            'index' => $book->indexTree(),
            'cover' => Media::url($book->images->first()?->path),
            'cover_blur' => $book->coverBlur(),
            'images' => $book->images
                ->map(fn ($image) => Media::url($image->path))
                ->filter()
                ->values()
                ->all(),
            'authors' => $book->authors->pluck('name')->all(),
            'categories' => $book->allCategories()
                ->map(fn (Category $category) => [
                    'name' => $category->name,
                    'slug' => $category->slug,
                ])
                ->all(),
            'library' => $book->library ? $this->library($book->library) : null,
        ];
    }

    /** @return array<string, mixed> */
    public function library(Library $library): array
    {
        return [
            'name' => $library->name,
            'slug' => $library->slug,
            'picture' => Media::url($library->picture),
            'is_verified' => $library->is_verified,
            'is_partner' => $library->is_partner,
            'has_physical_location' => $library->has_physical_location,
            'physical_location' => $library->physical_location,
        ];
    }
}
