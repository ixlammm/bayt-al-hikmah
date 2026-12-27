<?php

namespace App\Models;

use App\Support\Telegram\AuthorNameNormalizer;
use Database\Factories\AuthorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['display_name', 'normalized_name', 'source', 'source_id', 'embedding_model', 'embedded_at'])]
class Author extends Model
{
    /** @use HasFactory<AuthorFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::saving(function (Author $author) {
            if ($author->isDirty('display_name') || $author->normalized_name === null) {
                $author->normalized_name = AuthorNameNormalizer::normalize((string) $author->display_name);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'embedded_at' => 'datetime',
        ];
    }

    public function books(): BelongsToMany
    {
        return $this->belongsToMany(Book::class, 'book_authors')
            ->withPivot(['name', 'position'])
            ->orderBy('book_authors.position');
    }
}
