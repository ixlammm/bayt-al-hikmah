<?php

namespace App\Models;

use Database\Factories\NavGroupFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['nav_item_id', 'title', 'position'])]
class NavGroup extends Model
{
    /** @use HasFactory<NavGroupFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'position' => 'integer',
        ];
    }

    /** @return BelongsTo<NavItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(NavItem::class, 'nav_item_id');
    }

    /** @return HasMany<NavLink, $this> */
    public function links(): HasMany
    {
        return $this->hasMany(NavLink::class)->orderBy('position')->orderBy('id');
    }
}
