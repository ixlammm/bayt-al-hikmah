<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('books', function (Blueprint $table) {
            $table->id();
            $table->foreignId('library_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->string('title', 200);
            $table->unsignedSmallInteger('volumes_count')->default(1);
            $table->string('paper_quality', 100)->nullable();
            $table->string('verifier', 150)->nullable();
            $table->text('details')->nullable();
            $table->text('book_index')->nullable();
            $table->timestamps();

            $table->index(['category_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('books');
    }
};
