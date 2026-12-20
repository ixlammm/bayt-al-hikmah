<?php

namespace App\Models;

use Database\Factories\LibraryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'firebase_uid',
    'name',
    'owner_name',
    'description',
    'slug',
    'picture',
    'banner',
    'has_physical_location',
    'physical_location',
    'email',
    'phone',
    'show_contact_details',
    'is_verified',
    'is_partner',
    'is_trusted',
])]
class Library extends Model
{
    /** @use HasFactory<LibraryFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'has_physical_location' => 'boolean',
            'show_contact_details' => 'boolean',
            'is_verified' => 'boolean',
            'is_partner' => 'boolean',
            'is_trusted' => 'boolean',
            'points_balance' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function books(): HasMany
    {
        return $this->hasMany(Book::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class)->orderByDesc('id');
    }

    public function links(): HasMany
    {
        return $this->hasMany(LibraryLink::class)->orderBy('position')->orderBy('id');
    }

    public function pointTransactions(): HasMany
    {
        return $this->hasMany(PointTransaction::class)->orderByDesc('id');
    }

    public function telegramImports(): HasMany
    {
        return $this->hasMany(TelegramImport::class)->orderByDesc('id');
    }
}
