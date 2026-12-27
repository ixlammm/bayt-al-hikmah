<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One author line on a book. `author_id` is the reference to the authors
 * table when the name matched an existing author; `name` is always the text
 * that is shown, so a name without a matching author is still kept.
 */
#[Fillable(['book_id', 'author_id', 'name', 'position'])]
class BookAuthor extends Model
{
    protected function casts(): array
    {
        return [
            'position' => 'integer',
        ];
    }

    /** @return BelongsTo<Book, $this> */
    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    /** @return BelongsTo<Author, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Author::class);
    }
}
