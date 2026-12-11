<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['library_id', 'points', 'reason', 'reference_type', 'reference_id', 'note', 'created_at'])]
class PointTransaction extends Model
{
    /** Only `created_at` is stored; a ledger row never changes. */
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'points' => 'integer',
            'reference_id' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Library, $this> */
    public function library(): BelongsTo
    {
        return $this->belongsTo(Library::class);
    }
}
