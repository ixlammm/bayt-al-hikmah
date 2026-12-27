<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('libraries', function (Blueprint $table) {
            $table->integer('points_balance')->default(0)->after('is_trusted');
        });

        Schema::create('point_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('library_id')->constrained()->cascadeOnDelete();
            $table->integer('points');
            $table->string('reason', 40);
            $table->string('reference_type', 40)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('note', 255)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->unique(['library_id', 'reason', 'reference_type', 'reference_id']);
            $table->index(['library_id', 'id']);
        });

        // Every store that existed before points were introduced starts with
        // the same welcome balance as a newly registered store.
        $now = now();
        $initial = (int) config('points.initial', 500);

        DB::table('libraries')
            ->select('id')
            ->orderBy('id')
            ->chunkById(100, function ($libraries) use ($now, $initial) {
                $rows = $libraries->map(fn ($library) => [
                    'library_id' => $library->id,
                    'points' => $initial,
                    'reason' => 'welcome',
                    'reference_type' => 'library',
                    'reference_id' => $library->id,
                    'note' => null,
                    'created_at' => $now,
                ])->all();

                DB::table('point_transactions')->insertOrIgnore($rows);
            });

        DB::table('libraries')->update(['points_balance' => $initial]);
    }

    public function down(): void
    {
        Schema::dropIfExists('point_transactions');

        Schema::table('libraries', function (Blueprint $table) {
            $table->dropColumn('points_balance');
        });
    }
};
