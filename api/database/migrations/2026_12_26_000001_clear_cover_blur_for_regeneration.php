<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The first cover previews were tiny JPEGs that looked blocky when scaled
     * up. Clearing them lets the next read generate the improved WebP preview.
     */
    public function up(): void
    {
        DB::table('books')->whereNotNull('cover_blur')->update(['cover_blur' => null]);
    }

    public function down(): void
    {
        // The cleared previews cannot be restored; they regenerate on demand.
    }
};
