<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Documents numériques (DIG-001 à DIG-008) : plan de classement, types documentaires,
 * documents, versions (un fichier par version, empreinte SHA-256) et envois par morceaux.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('classification_nodes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('parent_id')->nullable()->index();
            $table->string('code', 20)->unique();
            $table->string('label', 120);
            $table->unsignedSmallInteger('version')->default(1);
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->timestamps();
        });
        Schema::table('classification_nodes', function (Blueprint $table) {
            $table->foreign('parent_id')->references('id')->on('classification_nodes')->restrictOnDelete();
        });

        Schema::create('document_types', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 10)->unique();
            $table->string('label', 80);
            // [{key, label, type: text|date|number}]
            $table->jsonb('required_fields')->default('[]');
            $table->foreignUuid('retention_rule_id')->nullable()->constrained('retention_rules')->nullOnDelete();
            $table->foreignUuid('classification_node_id')->nullable()->constrained('classification_nodes')->nullOnDelete();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('reference', 40)->unique();
            $table->string('title', 250);
            $table->foreignUuid('document_type_id')->constrained('document_types')->restrictOnDelete();
            $table->foreignUuid('service_id')->constrained('services')->restrictOnDelete();
            $table->foreignUuid('confidentiality_level_id')->constrained('confidentiality_levels')->restrictOnDelete();
            $table->foreignUuid('folder_id')->nullable()->constrained('folders')->nullOnDelete();
            $table->string('status', 12)->default('quarantaine')->index();
            $table->date('document_date');
            $table->jsonb('metadata')->default('{}');
            $table->boolean('legal_hold')->default(false);
            $table->foreignUuid('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('document_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('document_id')->constrained('documents')->cascadeOnDelete();
            $table->unsignedSmallInteger('version_no');
            $table->boolean('is_current')->default(true);
            $table->string('path', 255);
            $table->string('original_name', 255);
            $table->string('mime', 120);
            $table->unsignedBigInteger('size');
            $table->char('sha256', 64)->index();
            $table->string('comment', 500);
            $table->foreignUuid('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('av_status', 12)->default('en_attente');
            $table->string('ocr_status', 16)->default('en_attente');
            $table->timestamp('integrity_checked_at')->nullable();
            $table->boolean('integrity_ok')->default(true);
            $table->timestamps();
            $table->unique(['document_id', 'version_no']);
        });

        Schema::create('uploads', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('filename', 255);
            $table->unsignedBigInteger('size');
            $table->unsignedInteger('chunks')->default(0);
            $table->timestamps();
        });

        DB::statement('create sequence if not exists document_number_seq owned by documents.reference');
    }

    public function down(): void
    {
        Schema::dropIfExists('uploads');
        Schema::dropIfExists('document_versions');
        Schema::dropIfExists('documents');
        Schema::dropIfExists('document_types');
        Schema::dropIfExists('classification_nodes');
    }
};
