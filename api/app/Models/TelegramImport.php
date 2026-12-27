<?php

namespace App\Models;

use Database\Factories\TelegramImportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'library_id',
    'channel',
    'channel_title',
    'status',
    'requested_limit',
    'posts_scanned',
    'books_found',
    'points_spent',
    'failed_posts',
    'limit_reached',
    'error',
    'started_at',
    'finished_at',
])]
class TelegramImport extends Model
{
    /** @use HasFactory<TelegramImportFactory> */
    use HasFactory;

    public const STATUS_QUEUED = 'queued';

    public const STATUS_SCRAPING = 'scraping';

    public const STATUS_EXTRACTING = 'extracting';

    public const STATUS_REVIEW = 'review';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    public const STATUS_CANCELLED = 'cancelled';

    public const RUNNING_STATUSES = [
        self::STATUS_QUEUED,
        self::STATUS_SCRAPING,
        self::STATUS_EXTRACTING,
    ];

    protected function casts(): array
    {
        return [
            'requested_limit' => 'integer',
            'posts_scanned' => 'integer',
            'books_found' => 'integer',
            'points_spent' => 'integer',
            'failed_posts' => 'integer',
            'limit_reached' => 'boolean',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Library, $this> */
    public function library(): BelongsTo
    {
        return $this->belongsTo(Library::class);
    }

    /** @return HasMany<TelegramImportBook, $this> */
    public function candidates(): HasMany
    {
        return $this->hasMany(TelegramImportBook::class)->orderBy('id');
    }

    public function isRunning(): bool
    {
        return in_array($this->status, self::RUNNING_STATUSES, true);
    }
}
