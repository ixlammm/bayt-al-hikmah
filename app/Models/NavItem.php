<?php

namespace App\Models;

use Database\Factories\NavItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'label',
    'href',
    'category_id',
    'is_visible',
    'position',
    'promo_title',
    'promo_text',
    'promo_cta',
    'promo_href',
])]
class NavItem extends Model
{
    /** @use HasFactory<NavItemFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'is_visible' => 'boolean',
            'position' => 'integer',
        ];
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return HasMany<NavGroup, $this> */
    public function groups(): HasMany
    {
        return $this->hasMany(NavGroup::class)->orderBy('position')->orderBy('id');
    }

    public function hasPromo(): bool
    {
        return filled($this->promo_title) || filled($this->promo_cta);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('position')->orderBy('id');
    }

    public function scopeVisible($query)
    {
        return $query->where('is_visible', true);
    }
}
