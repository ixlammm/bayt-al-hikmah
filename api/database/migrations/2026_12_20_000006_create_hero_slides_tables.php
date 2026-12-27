<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hero_slides', function (Blueprint $table) {
            $table->id();
            $table->string('theme', 20)->default('sage');
            $table->string('eyebrow', 150)->nullable();
            $table->string('title', 200);
            $table->string('subtitle', 300)->nullable();
            $table->string('note', 150)->nullable();
            $table->string('cta', 100)->nullable();
            $table->string('href', 255)->nullable();
            $table->boolean('is_visible')->default(true);
            $table->unsignedInteger('position')->default(0)->index();
            $table->timestamps();
        });

        Schema::create('hero_slide_books', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hero_slide_id')->constrained()->cascadeOnDelete();
            $table->string('title', 150)->nullable();
            $table->string('image', 500)->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hero_slide_books');
        Schema::dropIfExists('hero_slides');
    }
};
