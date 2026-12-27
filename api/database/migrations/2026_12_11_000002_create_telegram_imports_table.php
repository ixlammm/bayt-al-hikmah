<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('library_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 64);
            $table->string('channel_title', 150)->nullable();
            $table->string('status', 24)->default('queued');
            $table->unsignedSmallInteger('requested_limit')->default(30);
            $table->unsignedSmallInteger('posts_scanned')->default(0);
            $table->unsignedSmallInteger('books_found')->default(0);
            $table->unsignedInteger('points_spent')->default(0);
            $table->unsignedSmallInteger('failed_posts')->default(0);
            $table->boolean('limit_reached')->default(false);
            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['library_id', 'status']);
            $table->index(['library_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_imports');
    }
};
