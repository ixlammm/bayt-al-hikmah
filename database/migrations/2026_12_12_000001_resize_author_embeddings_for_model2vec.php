<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $dimensions = (int) config('embeddings.dimensions', 256);

        DB::statement('DROP INDEX IF EXISTS authors_embedding_idx');
        DB::statement('ALTER TABLE authors DROP COLUMN IF EXISTS embedding');
        DB::statement("ALTER TABLE authors ADD COLUMN embedding vector({$dimensions}) NULL");
        DB::statement('CREATE INDEX authors_embedding_idx ON authors USING hnsw (embedding vector_cosine_ops)');
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('DROP INDEX IF EXISTS authors_embedding_idx');
        DB::statement('ALTER TABLE authors DROP COLUMN IF EXISTS embedding');
        DB::statement('ALTER TABLE authors ADD COLUMN embedding vector(1536) NULL');
        DB::statement('CREATE INDEX authors_embedding_idx ON authors USING hnsw (embedding vector_cosine_ops)');
    }
};
