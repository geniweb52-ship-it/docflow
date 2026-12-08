<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Import par lot (DIG-008, entité ImportBatch de l'annexe B.3) : paramètres communs du lot et liste des fichiers
 * attendus. Un fichier est identifié dans son lot par son nom et sa taille : un lot interrompu se reprend
 * en renvoyant les mêmes fichiers, sans créer de doublon.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_batches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('reference', 20)->unique();
            $table->string('label', 200);
            $table->string('status', 12)->default('en_cours');
            $table->foreignUuid('document_type_id')->constrained('document_types')->restrictOnDelete();
            $table->foreignUuid('service_id')->constrained('services')->restrictOnDelete();
            $table->foreignUuid('confidentiality_level_id')->constrained('confidentiality_levels')->restrictOnDelete();
            $table->foreignUuid('folder_id')->nullable()->constrained('folders')->nullOnDelete();
            $table->date('document_date');
            $table->jsonb('metadata')->default('{}');
            $table->timestamp('closed_at')->nullable();
            $table->uuid('created_by')->nullable()->index();
            $table->uuid('updated_by')->nullable();
            $table->timestamps();
        });
        DB::statement('create sequence if not exists import_batch_number_seq owned by import_batches.reference');

        Schema::create('import_batch_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('import_batch_id')->constrained('import_batches')->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->string('file_name', 255);
            $table->unsignedBigInteger('size');
            $table->string('title', 250);
            $table->string('status', 12)->default('en_attente');
            $table->char('sha256', 64)->nullable();
            $table->foreignUuid('document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->foreignUuid('duplicate_of_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->string('error', 500)->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->unique(['import_batch_id', 'file_name', 'size']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_batch_items');
        Schema::dropIfExists('import_batches');
    }
};
