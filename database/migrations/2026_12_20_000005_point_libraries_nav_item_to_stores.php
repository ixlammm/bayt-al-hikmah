<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Existing installs had the stores menu entry as an unfinished "#" link. */
    public function up(): void
    {
        DB::table('nav_items')
            ->where('label', 'المكتبات')
            ->whereNull('category_id')
            ->where(fn ($query) => $query->whereNull('href')->orWhere('href', '')->orWhere('href', '#'))
            ->update(['href' => '/stores']);
    }

    public function down(): void
    {
        DB::table('nav_items')
            ->where('label', 'المكتبات')
            ->where('href', '/stores')
            ->update(['href' => null]);
    }
};
