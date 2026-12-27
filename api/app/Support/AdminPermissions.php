<?php

namespace App\Support;

/**
 * Sections of the admin panel that can be granted to a member account.
 * Administrators always have every permission.
 */
final class AdminPermissions
{
    /** @var array<string, string> */
    public const LABELS = [
        'menu' => 'admin.permissions.menu',
        'topbar' => 'admin.permissions.topbar',
        'hero' => 'admin.permissions.hero',
        'categories' => 'admin.permissions.categories',
        'libraries' => 'admin.permissions.libraries',
        'books' => 'admin.permissions.books',
        'reviews' => 'admin.permissions.reviews',
        'authors' => 'admin.permissions.authors',
        'users' => 'admin.permissions.users',
        'ipguard' => 'admin.permissions.ipguard',
        'crowdsec' => 'admin.permissions.crowdsec',
    ];

    /** @var array<string, list<string>> */
    public const GROUPS = [
        'content' => ['menu', 'topbar', 'hero'],
        'catalogue' => ['categories', 'libraries', 'books', 'reviews', 'authors'],
        'administration' => ['users', 'ipguard', 'crowdsec'],
    ];

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys(self::LABELS);
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return array_map(fn (string $key) => __($key), self::LABELS);
    }
}
