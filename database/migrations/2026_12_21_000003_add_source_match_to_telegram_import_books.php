<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('telegram_import_books', function (Blueprint $table) {
            $table->json('source_match')->nullable()->after('cover_path');
        });
    }

    public function down(): void
    {
        Schema::table('telegram_import_books', function (Blueprint $table) {
            $table->dropColumn('source_match');
        });
    }
};
