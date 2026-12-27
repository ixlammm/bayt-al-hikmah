<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('book_authors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('book_id')->constrained()->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 255);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->index(['book_id', 'position']);
        });

        // Carry the existing pivot rows over, snapshotting the author's name
        // so a deleted author still leaves readable text on the book.
        DB::table('book_author')
            ->join('authors', 'authors.id', '=', 'book_author.author_id')
            ->orderBy('book_author.book_id')
            ->orderBy('book_author.position')
            ->select([
                'book_author.book_id',
                'book_author.author_id',
                'book_author.position',
                'authors.display_name as name',
            ])
            ->get()
            ->each(fn ($row) => DB::table('book_authors')->insert([
                'book_id' => $row->book_id,
                'author_id' => $row->author_id,
                'name' => $row->name,
                'position' => $row->position,
                'created_at' => now(),
                'updated_at' => now(),
            ]));

        Schema::dropIfExists('book_author');
    }

    public function down(): void
    {
        Schema::create('book_author', function (Blueprint $table) {
            $table->foreignId('book_id')->constrained()->cascadeOnDelete();
            $table->foreignId('author_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position')->default(0);

            $table->primary(['book_id', 'author_id']);
        });

        DB::table('book_authors')
            ->whereNotNull('author_id')
            ->orderBy('book_id')
            ->orderBy('position')
            ->get()
            ->each(fn ($row) => DB::table('book_author')->insert([
                'book_id' => $row->book_id,
                'author_id' => $row->author_id,
                'position' => $row->position,
            ]));

        Schema::dropIfExists('book_authors');
    }
};
