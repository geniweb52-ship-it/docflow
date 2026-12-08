<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * OCR (DIG-007, §4.4) : texte extrait, langue, moteur et statut par version ; dérivé PDF/A séparé de l'original
 * (DIG-005). Le texte de la version courante est recopié sur le document pour entrer dans l'index plein texte,
 * avec un poids plus faible que le titre et les métadonnées (C).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('document_versions', function (Blueprint $table) {
            $table->text('ocr_text')->nullable();
            $table->string('ocr_language', 20)->nullable();
            $table->string('ocr_engine', 80)->nullable();
            $table->timestamp('ocr_processed_at')->nullable();
            $table->string('ocr_error', 255)->nullable();
            $table->string('derivative_path')->nullable();
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->text('ocr_text')->nullable();
        });

        $this->recreateSearchVector(withOcr: true);
    }

    public function down(): void
    {
        $this->recreateSearchVector(withOcr: false);

        Schema::table('documents', function (Blueprint $table) {
            $table->dropColumn('ocr_text');
        });
        Schema::table('document_versions', function (Blueprint $table) {
            $table->dropColumn(['ocr_text', 'ocr_language', 'ocr_engine', 'ocr_processed_at', 'ocr_error', 'derivative_path']);
        });
    }

    private function recreateSearchVector(bool $withOcr): void
    {
        $ocr = $withOcr ? "\n                || setweight(to_tsvector('docflow_fr'::regconfig, coalesce(ocr_text, '')), 'C')" : '';

        DB::statement('DROP INDEX IF EXISTS documents_search_vector_index');
        DB::statement('ALTER TABLE documents DROP COLUMN IF EXISTS search_vector');
        DB::statement(<<<SQL
            ALTER TABLE documents ADD COLUMN search_vector tsvector GENERATED ALWAYS AS (
                setweight(to_tsvector('docflow_fr'::regconfig, coalesce(title, '') || ' ' || reference), 'A')
                || setweight(jsonb_to_tsvector('docflow_fr'::regconfig, metadata, '["string", "numeric"]'), 'B'){$ocr}
            ) STORED
        SQL);
        DB::statement('CREATE INDEX documents_search_vector_index ON documents USING gin (search_vector)');
    }
};
