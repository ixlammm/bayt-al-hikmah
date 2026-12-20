<?php

namespace App\Models;

use Database\Factories\BookFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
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
    'publisher',
    'details',
    'price',
    'quantity',
    'status',
    'review_message',
    'reviewed_at',
    'source',
    'source_id',
    'source_url',
])]
class Book extends Model
{
    /** @use HasFactory<BookFactory> */
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_UNDER_REVIEW = 'under_review';

    public const STATUS_PUBLISHED = 'published';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_UNDER_REVIEW,
        self::STATUS_PUBLISHED,
    ];

    protected function casts(): array
    {
        return [
            'volumes_count' => 'integer',
            'price' => 'integer',
            'quantity' => 'integer',
            'reviewed_at' => 'datetime',
        ];
    }

    /** @param  Builder<Book>  $query */
    public function scopePublished($query)
    {
        return $query->where('status', self::STATUS_PUBLISHED);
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

    public function authors(): HasMany
    {
        return $this->hasMany(BookAuthor::class)->orderBy('position')->orderBy('id');
    }

    /** The book's named authors in order; a name may or may not be linked to an Author row. */
    public function authorNames(): array
    {
        return $this->authors->pluck('name')->all();
    }

    public function images(): HasMany
    {
        return $this->hasMany(BookImage::class)->orderBy('position')->orderBy('id');
    }

    public function indexNodes(): HasMany
    {
        return $this->hasMany(BookIndexNode::class)->orderBy('position')->orderBy('id');
    }

    /** The index as a nested array of `{title, children}` nodes. */
    public function indexTree(): array
    {
        $nodes = $this->relationLoaded('indexNodes') ? $this->indexNodes : $this->indexNodes()->get();
        $grouped = $nodes->groupBy(fn (BookIndexNode $node) => $node->parent_id ?? 0);

        $build = function (int $parentId) use (&$build, $grouped): array {
            return ($grouped->get($parentId) ?? collect())
                ->map(fn (BookIndexNode $node) => [
                    'title' => $node->title,
                    'children' => $build($node->id),
                ])
                ->values()
                ->all();
        };

        return $build(0);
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
