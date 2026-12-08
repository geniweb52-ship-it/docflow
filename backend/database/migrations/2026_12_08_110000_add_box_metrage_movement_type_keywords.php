<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Compléments au cahier des charges :
 * - PHY-002 : métrage linéaire d'une boîte ;
 * - PHY-005 : type de chaque mouvement (les anciens deviennent « transfert ») ;
 * - GED-001 : mots-clés d'un document, indexés en plein texte avec le poids des métadonnées (B).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('boxes', function (Blueprint $table) {
            $table->decimal('linear_meters', 6, 2)->nullable();
        });
        Schema::table('movements', function (Blueprint $table) {
            $table->string('movement_type', 20)->default('transfert')->index();
        });
        Schema::table('documents', function (Blueprint $table) {
            $table->jsonb('keywords')->default('[]');
        });

        $this->recreateSearchVector(withKeywords: true);
    }

    public function down(): void
    {
        $this->recreateSearchVector(withKeywords: false);
        Schema::table('documents', fn (Blueprint $table) => $table->dropColumn('keywords'));
        Schema::table('movements', fn (Blueprint $table) => $table->dropColumn('movement_type'));
        Schema::table('boxes', fn (Blueprint $table) => $table->dropColumn('linear_meters'));
    }

    private function recreateSearchVector(bool $withKeywords): void
    {
        $keywords = $withKeywords ? "\n                || setweight(jsonb_to_tsvector('docflow_fr'::regconfig, keywords, '[\"string\"]'), 'B')" : '';

        DB::statement('DROP INDEX IF EXISTS documents_search_vector_index');
        DB::statement('ALTER TABLE documents DROP COLUMN IF EXISTS search_vector');
        DB::statement(<<<SQL
            ALTER TABLE documents ADD COLUMN search_vector tsvector GENERATED ALWAYS AS (
                setweight(to_tsvector('docflow_fr'::regconfig, coalesce(title, '') || ' ' || reference), 'A')
                || setweight(jsonb_to_tsvector('docflow_fr'::regconfig, metadata, '["string", "numeric"]'), 'B'){$keywords}
                || setweight(to_tsvector('docflow_fr'::regconfig, coalesce(ocr_text, '')), 'C')
            ) STORED
        SQL);
        DB::statement('CREATE INDEX documents_search_vector_index ON documents USING gin (search_vector)');
    }
};
