<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Journal d'audit (CDC §6.4) : écriture seule.
 * - `seq` fixe l'ordre de la chaîne ; `prev_hash` / `hash` la rendent vérifiable (audit:verify).
 * - Un déclencheur refuse toute modification ou suppression, quel que soit l'utilisateur SQL.
 *   En production, l'utilisateur de l'application n'a en plus que INSERT et SELECT (voir docs/exploitation.md).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->bigInteger('seq')->generatedAs()->always()->unique();
            $table->uuid('actor_id')->nullable()->index();
            $table->string('actor_label', 60);
            $table->string('action', 60)->index();
            $table->string('object_type', 40)->nullable();
            $table->uuid('object_id')->nullable();
            $table->string('object_reference', 80)->nullable()->index();
            $table->string('result', 10);
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->jsonb('context')->default('{}');
            $table->timestampTz('occurred_at')->index();
            $table->char('prev_hash', 64);
            $table->char('hash', 64)->unique();
            $table->index(['object_type', 'object_id']);
        });

        // Revu (CDC §6.5) : DDL statique, aucune donnée utilisateur.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION audit_events_read_only() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'Le journal d''audit est en écriture seule (% interdit).', TG_OP
                    USING ERRCODE = 'insufficient_privilege';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER audit_events_no_update_delete
                BEFORE UPDATE OR DELETE ON audit_events
                FOR EACH ROW EXECUTE FUNCTION audit_events_read_only();

            CREATE TRIGGER audit_events_no_truncate
                BEFORE TRUNCATE ON audit_events
                FOR EACH STATEMENT EXECUTE FUNCTION audit_events_read_only();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_events');
        DB::unprepared('DROP FUNCTION IF EXISTS audit_events_read_only()');
    }
};
