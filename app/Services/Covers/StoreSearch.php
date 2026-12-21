<?php

namespace App\Services\Covers;

interface StoreSearch
{
    /**
     * Search every configured store for each title.
     *
     * @param  list<string>  $titles
     * @return list<list<array<string, mixed>>>
     */
    public function searchMany(array $titles): array;
}
