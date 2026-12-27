<?php

namespace App\Models;

use Database\Factories\NavLinkFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['nav_group_id', 'label', 'href', 'category_id', 'position'])]
class NavLink extends Model
{
    /** @use HasFactory<NavLinkFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'position' => 'integer',
        ];
    }

    /** @return BelongsTo<NavGroup, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(NavGroup::class, 'nav_group_id');
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
}
