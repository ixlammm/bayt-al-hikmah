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
            $table->string('color', 20)->default('#e9ddcb')->after('image');
            $table->integer('rotation')->default(0)->after('color');
        });

        $colors = ['#e9ddcb', '#d8c7ae', '#f1e7d8', '#cbb79d'];
        $turns = [-6, 3, -3, 6];

        DB::table('hero_slide_books')->orderBy('id')->get()->each(function ($book) use ($colors, $turns) {
            $slot = (int) $book->position;

            DB::table('hero_slide_books')->where('id', $book->id)->update([
                'color' => $colors[$slot % count($colors)],
                'rotation' => $turns[$slot % count($turns)],
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('hero_slide_books', function (Blueprint $table) {
            $table->dropColumn(['color', 'rotation']);
        });
    }
};
