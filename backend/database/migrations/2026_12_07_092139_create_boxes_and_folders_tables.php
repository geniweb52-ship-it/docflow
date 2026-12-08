<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Archives physiques (PHY-002, PHY-003) : règles de conservation, boîtes rangées sur une tablette,
 * dossiers classés dans une boîte. Les références sont tirées de séquences PostgreSQL (jamais réutilisées).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('retention_rules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('category', 120)->unique();
            $table->unsignedSmallInteger('duration_months');
            $table->string('trigger_event', 120);
            $table->string('final_disposition', 12);
            $table->string('approved_by', 120);
            $table->timestamp('approved_at');
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('boxes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('reference', 30)->unique();
            $table->string('title', 200);
            $table->foreignUuid('service_id')->constrained('services')->restrictOnDelete();
            $table->foreignUuid('confidentiality_level_id')->constrained('confidentiality_levels')->restrictOnDelete();
            $table->foreignUuid('retention_rule_id')->nullable()->constrained('retention_rules')->nullOnDelete();
            $table->foreignUuid('location_id')->constrained('locations')->restrictOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('typology', 120);
            $table->string('classification', 120)->nullable();
            $table->date('date_from');
            $table->date('date_to');
            $table->string('status', 16)->default('disponible')->index();
            $table->string('condition', 30)->default('Bon');
            $table->foreignUuid('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('folders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('box_id')->constrained('boxes')->restrictOnDelete();
            $table->string('reference', 30)->unique();
            $table->string('title', 200);
            $table->string('dates_label', 40)->default('');
            $table->unsignedInteger('digitized_pages')->nullable();
            $table->string('status', 16)->default('en_place');
            $table->foreignUuid('confidentiality_level_id')->constrained('confidentiality_levels')->restrictOnDelete();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->timestamps();
        });

        // Rattachées à leur table : supprimées avec elle (migrate:fresh ne supprime pas les séquences isolées)
        DB::statement('create sequence if not exists box_number_seq owned by boxes.reference');
        DB::statement('create sequence if not exists folder_number_seq owned by folders.reference');
    }

    public function down(): void
    {
        DB::statement('drop sequence if exists folder_number_seq');
        DB::statement('drop sequence if exists box_number_seq');
        Schema::dropIfExists('folders');
        Schema::dropIfExists('boxes');
        Schema::dropIfExists('retention_rules');
    }
};
