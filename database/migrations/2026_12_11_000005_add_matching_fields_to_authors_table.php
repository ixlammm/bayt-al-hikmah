<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $pgsql = DB::getDriverName() === 'pgsql';

        if ($pgsql) {
            // Author matching uses trigram similarity as a candidate source,
            // and pgvector for the embedding top-five.
            DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
            DB::statement('CREATE EXTENSION IF NOT EXISTS vector');
        }

        Schema::table('authors', function (Blueprint $table) {
            $table->string('normalized_name', 255)->nullable()->after('display_name');
            $table->string('embedding_model', 100)->nullable();
            $table->timestamp('embedded_at')->nullable();
            $table->index('normalized_name');
        });

        if ($pgsql) {
            $dimensions = (int) config('ai.embedding_dimensions', 1536);

            DB::statement("ALTER TABLE authors ADD COLUMN embedding vector({$dimensions}) NULL");
            DB::statement('CREATE INDEX authors_embedding_idx ON authors USING hnsw (embedding vector_cosine_ops)');
            DB::statement('CREATE INDEX authors_normalized_name_trgm_idx ON authors USING gin (normalized_name gin_trgm_ops)');
        } else {
            // SQLite has no vector type; tests that need embeddings use a fake.
            Schema::table('authors', function (Blueprint $table) {
                $table->text('embedding')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS authors_embedding_idx');
            DB::statement('DROP INDEX IF EXISTS authors_normalized_name_trgm_idx');
        }

        Schema::table('authors', function (Blueprint $table) {
            $table->dropIndex(['normalized_name']);
            $table->dropColumn(['normalized_name', 'embedding', 'embedding_model', 'embedded_at']);
        });
    }
};
