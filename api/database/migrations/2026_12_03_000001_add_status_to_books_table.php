<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('books', function (Blueprint $table) {
            $table->string('status', 20)->default('published')->after('details')->index();
            $table->text('review_message')->nullable()->after('status');
            $table->timestamp('reviewed_at')->nullable()->after('review_message');
        });
    }

    public function down(): void
    {
        Schema::table('books', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropColumn(['status', 'review_message', 'reviewed_at']);
        });
    }
};
