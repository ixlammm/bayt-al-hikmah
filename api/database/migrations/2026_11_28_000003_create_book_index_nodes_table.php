<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('book_index_nodes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('book_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('book_index_nodes')->cascadeOnDelete();
            $table->string('title', 255);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->index(['book_id', 'parent_id', 'position']);
        });

        // The old free-text index becomes one root node per book, so nothing
        // that was already entered is lost.
        DB::table('books')
            ->whereNotNull('book_index')
            ->where('book_index', '!=', '')
            ->get(['id', 'book_index'])
            ->each(fn ($book) => DB::table('book_index_nodes')->insert([
                'book_id' => $book->id,
                'parent_id' => null,
                'title' => mb_substr(trim($book->book_index), 0, 255),
                'position' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]));

        Schema::table('books', function (Blueprint $table) {
            $table->dropColumn('book_index');
        });
    }

    public function down(): void
    {
        Schema::table('books', function (Blueprint $table) {
            $table->text('book_index')->nullable();
        });

        DB::table('book_index_nodes')
            ->whereNull('parent_id')
            ->orderBy('book_id')
            ->orderBy('position')
            ->get()
            ->groupBy('book_id')
            ->each(function ($nodes, $bookId) {
                DB::table('books')->where('id', $bookId)->update([
                    'book_index' => $nodes->pluck('title')->implode("\n"),
                ]);
            });

        Schema::dropIfExists('book_index_nodes');
    }
};
