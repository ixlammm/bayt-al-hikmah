<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_import_books', function (Blueprint $table) {
            $table->id();
            $table->foreignId('telegram_import_id')->constrained()->cascadeOnDelete();
            $table->foreignId('library_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 64);
            $table->unsignedBigInteger('message_id');
            $table->unsignedSmallInteger('book_index')->default(0);
            $table->string('message_url', 500)->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->text('source_text');
            $table->string('title', 200)->nullable();
            $table->unsignedSmallInteger('volumes_count')->default(1);
            $table->string('paper_quality', 100)->nullable();
            $table->string('verifier', 150)->nullable();
            $table->string('publisher', 150)->nullable();
            $table->text('details')->nullable();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->json('author_matches')->nullable();
            $table->string('cover_path', 500)->nullable();
            $table->string('status', 24)->default('extracted');
            $table->foreignId('book_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            // One Telegram post is read once per store; the same message can
            // carry several books, hence the book index.
            $table->unique(['library_id', 'channel', 'message_id', 'book_index']);
            $table->index(['telegram_import_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_import_books');
    }
};
