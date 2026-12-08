<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Recherche plein texte (CDC SRH-001) : configuration française insensible aux accents (« general » trouve « général »)
 * et vecteurs calculés par PostgreSQL, indexés en GIN, sur les documents et les dossiers physiques.
 * Titre et référence pèsent plus (A) que les métadonnées (B).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS unaccent');
        // migrate:fresh supprime les tables mais pas les configurations de recherche : on repart d'une configuration neuve
        DB::statement('DROP TEXT SEARCH CONFIGURATION IF EXISTS docflow_fr');
        DB::statement('CREATE TEXT SEARCH CONFIGURATION docflow_fr (COPY = pg_catalog.french)');
        DB::statement('ALTER TEXT SEARCH CONFIGURATION docflow_fr ALTER MAPPING FOR hword, hword_part, word WITH unaccent, french_stem');

        DB::statement(<<<'SQL'
            ALTER TABLE documents ADD COLUMN search_vector tsvector GENERATED ALWAYS AS (
                setweight(to_tsvector('docflow_fr'::regconfig, coalesce(title, '') || ' ' || reference), 'A')
                || setweight(jsonb_to_tsvector('docflow_fr'::regconfig, metadata, '["string", "numeric"]'), 'B')
            ) STORED
        SQL);
        DB::statement('CREATE INDEX documents_search_vector_index ON documents USING gin (search_vector)');

        DB::statement(<<<'SQL'
            ALTER TABLE folders ADD COLUMN search_vector tsvector GENERATED ALWAYS AS (
                setweight(to_tsvector('docflow_fr'::regconfig, coalesce(title, '') || ' ' || reference), 'A')
                || setweight(to_tsvector('docflow_fr'::regconfig, coalesce(dates_label, '')), 'B')
            ) STORED
        SQL);
        DB::statement('CREATE INDEX folders_search_vector_index ON folders USING gin (search_vector)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE folders DROP COLUMN IF EXISTS search_vector');
        DB::statement('ALTER TABLE documents DROP COLUMN IF EXISTS search_vector');
        DB::statement('DROP TEXT SEARCH CONFIGURATION IF EXISTS docflow_fr');
    }
};
