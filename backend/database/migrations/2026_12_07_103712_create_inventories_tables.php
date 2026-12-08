<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Campagnes d'inventaire par zone (PHY-007). La liste théorique des boîtes est figée à l'ouverture
 * dans inventory_findings ; chaque scan met à jour le constat de la boîte ou en ajoute un.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('reference', 20)->unique();
            $table->foreignUuid('zone_id')->constrained('locations')->restrictOnDelete();
            $table->string('zone_label', 60);
            $table->string('status', 12)->default('en_cours')->index();
            $table->timestamp('started_at');
            $table->timestamp('closed_at')->nullable();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('inventory_findings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('inventory_id')->constrained('inventories')->cascadeOnDelete();
            $table->foreignUuid('box_id')->nullable()->constrained('boxes')->nullOnDelete();
            $table->string('code', 40);
            // Vrai pour les boîtes de la liste théorique figée à l'ouverture
            $table->boolean('expected')->default(false);
            $table->string('title', 200)->nullable();
            $table->foreignUuid('expected_location_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->string('expected_label', 200)->nullable();
            $table->foreignUuid('found_location_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->string('found_label', 200)->nullable();
            $table->string('result', 12)->default('manquant');
            $table->timestamp('scanned_at')->nullable();
            $table->foreignUuid('scanned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['inventory_id', 'code']);
        });

        DB::statement('create sequence if not exists inventory_number_seq owned by inventories.reference');
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_findings');
        Schema::dropIfExists('inventories');
    }
};
