<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Relations entre documents (GED-004) : « source est {type} de cible » (annexe, pièce justificative, avenant…).
 * Les fichiers ne sont pas dupliqués : la relation ne relie que les fiches.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_relations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('source_id')->constrained('documents')->restrictOnDelete();
            $table->foreignUuid('target_id')->constrained('documents')->restrictOnDelete();
            $table->string('type', 30);
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->timestamps();
            $table->unique(['source_id', 'target_id', 'type']);
            $table->index('target_id');
        });
        DB::statement('alter table document_relations add constraint document_relations_not_self check (source_id <> target_id)');
    }

    public function down(): void
    {
        Schema::dropIfExists('document_relations');
    }
};
