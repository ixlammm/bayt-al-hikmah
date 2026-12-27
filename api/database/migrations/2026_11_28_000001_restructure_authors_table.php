<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('authors', function (Blueprint $table) {
            $table->dropUnique(['name']);
        });

        Schema::table('authors', function (Blueprint $table) {
            $table->renameColumn('name', 'display_name');
        });

        Schema::table('authors', function (Blueprint $table) {
            $table->string('source', 50)->nullable()->after('display_name');
            $table->string('source_id', 100)->nullable()->after('source');
            $table->index('display_name');
            $table->unique(['source', 'source_id']);
        });
    }

    public function down(): void
    {
        Schema::table('authors', function (Blueprint $table) {
            $table->dropUnique(['source', 'source_id']);
            $table->dropIndex(['display_name']);
            $table->dropColumn(['source', 'source_id']);
        });

        Schema::table('authors', function (Blueprint $table) {
            $table->renameColumn('display_name', 'name');
        });

        Schema::table('authors', function (Blueprint $table) {
            $table->unique('name');
        });
    }
};
