<?php

namespace App\Support;

use App\Models\Library;
use App\Models\LibraryLink;

/**
 * Public store/library shapes for the stores directory, store page and search.
 */
class LibraryPresenter
{
    /** @return array<string, mixed> */
    public function summary(Library $library): array
    {
        return [
            'id' => $library->id,
            'name' => $library->name,
            'slug' => $library->slug,
            'description' => $library->description,
            'picture' => Media::url($library->picture),
            'banner' => Media::url($library->banner),
            'has_physical_location' => $library->has_physical_location,
            'physical_location' => $library->physical_location,
            'is_verified' => $library->is_verified,
            'is_partner' => $library->is_partner,
            'books_count' => (int) ($library->published_books_count ?? 0),
        ];
    }

    /** @return array<string, mixed> */
    public function detail(Library $library): array
    {
        $library->loadMissing('links');

        $showContact = (bool) $library->show_contact_details;

        return array_merge($this->summary($library), [
            'phone' => $showContact ? $library->phone : null,
            'email' => $showContact ? $library->email : null,
            'show_contact_details' => $showContact,
            'links' => $library->links
                ->map(fn (LibraryLink $link) => [
                    'url' => $link->url,
                    'platform' => $link->platform,
                    'label' => $link->label,
                ])
                ->all(),
        ]);
    }
}
