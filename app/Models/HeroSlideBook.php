<?php

namespace App\Models;

use Database\Factories\HeroSlideBookFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['hero_slide_id', 'title', 'image', 'position'])]
class HeroSlideBook extends Model
{
    /** @use HasFactory<HeroSlideBookFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'position' => 'integer',
        ];
    }

    /** @return BelongsTo<HeroSlide, $this> */
    public function slide(): BelongsTo
    {
        return $this->belongsTo(HeroSlide::class, 'hero_slide_id');
    }
}
