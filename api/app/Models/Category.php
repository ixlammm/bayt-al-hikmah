<?php

namespace App\Models;

use Database\Factories\CategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'slug', 'description', 'position'])]
class Category extends Model
{
    /** @use HasFactory<CategoryFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'position' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** The storefront path a menu entry pointing at this category should use. */
    public function url(): string
    {
        return '/'.$this->slug;
    }

    /** Books whose primary category is this one. */
    public function books(): HasMany
    {
        return $this->hasMany(Book::class);
    }

    /** Books that list this category as an additional category. */
    public function additionalBooks(): BelongsToMany
    {
        return $this->belongsToMany(Book::class);
    }

    /** @param  Builder<Category>  $query */
    public function scopeOrdered($query)
    {
        return $query->orderBy('position')->orderBy('name');
    }
}
