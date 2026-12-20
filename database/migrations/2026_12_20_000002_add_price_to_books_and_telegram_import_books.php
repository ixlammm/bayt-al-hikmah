<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('books', function (Blueprint $table) {
            $table->unsignedInteger('price')->nullable();
        });

        Schema::table('telegram_import_books', function (Blueprint $table) {
            $table->unsignedInteger('price')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('telegram_import_books', function (Blueprint $table) {
            $table->dropColumn('price');
        });

        Schema::table('books', function (Blueprint $table) {
            $table->dropColumn('price');
        });
    }
};
