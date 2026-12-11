<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('books', function (Blueprint $table) {
            $table->string('publisher', 150)->nullable()->after('verifier');
            $table->string('source', 32)->nullable()->after('reviewed_at');
            $table->string('source_id', 128)->nullable()->after('source');
            $table->string('source_url', 500)->nullable()->after('source_id');

            // Imported books are deduplicated by their source message. Manual
            // books have a null source, and Postgres allows many nulls.
            $table->unique(['library_id', 'source', 'source_id']);
        });
    }

    public function down(): void
    {
        Schema::table('books', function (Blueprint $table) {
            $table->dropUnique(['library_id', 'source', 'source_id']);
            $table->dropColumn(['publisher', 'source', 'source_id', 'source_url']);
        });
    }
};
