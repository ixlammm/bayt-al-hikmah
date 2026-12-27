<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hero_slide_books', function (Blueprint $table) {
            $table->foreignId('book_id')->nullable()->after('hero_slide_id')->constrained('books')->cascadeOnDelete();
        });

        $bookIds = DB::table('books')
            ->where('status', 'published')
            ->orderByDesc('id')
            ->pluck('id')
            ->all();

        if ($bookIds !== []) {
            DB::table('hero_slide_books')->orderBy('id')->get()->each(function ($book, $index) use ($bookIds) {
                DB::table('hero_slide_books')->where('id', $book->id)->update([
                    'book_id' => $bookIds[$index % count($bookIds)],
                ]);
            });
        }

        Schema::table('hero_slide_books', function (Blueprint $table) {
            $table->dropColumn(['title', 'image']);
        });
    }

    public function down(): void
    {
        Schema::table('hero_slide_books', function (Blueprint $table) {
            $table->string('title', 150)->nullable()->after('hero_slide_id');
            $table->string('image', 500)->nullable()->after('title');
        });

        Schema::table('hero_slide_books', function (Blueprint $table) {
            $table->dropConstrainedForeignId('book_id');
        });
    }
};
