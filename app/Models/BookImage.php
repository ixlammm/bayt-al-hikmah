<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Throwable;

#[Fillable(['book_id', 'path', 'position'])]
class BookImage extends Model
{
    protected function casts(): array
    {
        return [
            'position' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        $refresh = function (BookImage $image): void {
            try {
                $image->book?->refreshCoverBlur();
            } catch (Throwable) {
                // Missing files or unavailable GD should not break saving a book.
            }
        };

        static::saved($refresh);
        static::deleted($refresh);
    }

    /** @return BelongsTo<Book, $this> */
    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }
}
