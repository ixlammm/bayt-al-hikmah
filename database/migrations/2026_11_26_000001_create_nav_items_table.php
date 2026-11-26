<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nav_items', function (Blueprint $table) {
            $table->id();
            $table->string('label', 100);
            $table->string('href', 255)->nullable();
            $table->boolean('is_visible')->default(true);
            $table->unsignedInteger('position')->default(0)->index();
            $table->string('promo_title', 150)->nullable();
            $table->string('promo_text', 255)->nullable();
            $table->string('promo_cta', 100)->nullable();
            $table->string('promo_href', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nav_items');
    }
};
