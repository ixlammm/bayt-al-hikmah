<?php

namespace App\Models;

use Database\Factories\HeroSlideFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'theme',
    'eyebrow',
    'title',
    'subtitle',
    'note',
    'cta',
    'href',
    'is_visible',
    'position',
])]
class HeroSlide extends Model
{
    /** @use HasFactory<HeroSlideFactory> */
    use HasFactory;

    public const THEMES = ['sage', 'festive', 'winter'];

    public const MAX_BOOKS = 6;

    protected function casts(): array
    {
        return [
            'is_visible' => 'boolean',
            'position' => 'integer',
        ];
    }

    /** @return HasMany<HeroSlideBook, $this> */
    public function books(): HasMany
    {
        return $this->hasMany(HeroSlideBook::class)->orderBy('position')->orderBy('id');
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
