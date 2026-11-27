<?php

namespace App\Models;

use Database\Factories\BookFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

#[Fillable([
    'library_id',
    'category_id',
    'title',
    'volumes_count',
    'paper_quality',
    'verifier',
    'details',
    'book_index',
])]
class Book extends Model
{
    /** @use HasFactory<BookFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'volumes_count' => 'integer',
        ];
    }

    /** @return BelongsTo<Library, $this> */
    public function library(): BelongsTo
    {
        return $this->belongsTo(Library::class);
    }

    /** The primary category, shown in `/slug` and used for the menu entry. */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** Additional categories the book also appears under. */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class);
    }

    public function authors(): BelongsToMany
    {
        return $this->belongsToMany(Author::class, 'book_author')
            ->withPivot('position')
            ->orderBy('book_author.position');
    }

    public function images(): HasMany
    {
        return $this->hasMany(BookImage::class)->orderBy('position')->orderBy('id');
    }

    /** Every category the book is listed under, primary first. */
    public function allCategories(): Collection
    {
        return collect([$this->category])
            ->filter()
            ->concat($this->categories)
            ->unique('id')
            ->values();
    }
}
