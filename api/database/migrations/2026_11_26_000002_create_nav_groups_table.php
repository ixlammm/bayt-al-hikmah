<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nav_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('nav_item_id')->constrained()->cascadeOnDelete();
            $table->string('title', 100)->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nav_groups');
    }
};
