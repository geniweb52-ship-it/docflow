<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Référentiels nécessaires aux comptes : services (Organization) et niveaux de confidentialité (Classification).
 * Toutes les tables : clé UUID v7, created_at/updated_at, created_by/updated_by (CDC §5.2).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('services', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 6)->unique();
            $table->string('name', 120);
            $table->string('direction', 120);
            $table->uuid('parent_id')->nullable()->index();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        // Clé vers la même table : ajoutée après la création de la clé primaire
        Schema::table('services', function (Blueprint $table) {
            $table->foreign('parent_id')->references('id')->on('services')->nullOnDelete();
        });

        Schema::create('confidentiality_levels', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 20)->unique();
            $table->string('label', 60);
            $table->unsignedSmallInteger('rank')->unique();
            $table->string('description', 255)->default('');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('confidentiality_levels');
        Schema::dropIfExists('services');
    }
};
