<?php

namespace App\Models;

use Database\Factories\TelegramImportBookFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'telegram_import_id',
    'library_id',
    'channel',
    'message_id',
    'book_index',
    'message_url',
    'posted_at',
    'source_text',
    'title',
    'volumes_count',
    'paper_quality',
    'verifier',
    'publisher',
    'details',
    'price',
    'category_id',
    'author_matches',
    'cover_path',
    'source_match',
    'status',
    'book_id',
])]
class TelegramImportBook extends Model
{
    /** @use HasFactory<TelegramImportBookFactory> */
    use HasFactory;

    public const STATUS_EXTRACTED = 'extracted';

    public const STATUS_IMPORTED = 'imported';

    public const STATUS_SKIPPED = 'skipped';

    protected function casts(): array
    {
        return [
            'message_id' => 'integer',
            'book_index' => 'integer',
            'posted_at' => 'datetime',
            'volumes_count' => 'integer',
            'price' => 'integer',
            'author_matches' => 'array',
            'source_match' => 'array',
        ];
    }

    /** @return BelongsTo<TelegramImport, $this> */
    public function import(): BelongsTo
    {
        return $this->belongsTo(TelegramImport::class, 'telegram_import_id');
    }

    /** @return BelongsTo<Library, $this> */
    public function library(): BelongsTo
    {
        return $this->belongsTo(Library::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return BelongsTo<Book, $this> */
    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }
}
