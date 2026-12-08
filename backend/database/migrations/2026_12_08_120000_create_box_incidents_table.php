<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fiches d'incident matériel (PHY-009) : humidité, poussière, déchirure, infestation, emballage défectueux…
 * rattachées à une boîte (et éventuellement à un de ses dossiers). Une fiche se clôt, elle ne se supprime pas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('box_incidents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('reference', 30)->unique();
            $table->foreignUuid('box_id')->constrained('boxes')->restrictOnDelete();
            $table->foreignUuid('folder_id')->nullable()->constrained('folders')->nullOnDelete();
            $table->string('type', 30);
            $table->string('severity', 20);
            $table->text('description');
            $table->text('immediate_action')->nullable();
            $table->string('status', 20)->default('ouverte')->index();
            $table->foreignUuid('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reported_at');
            $table->text('resolution')->nullable();
            $table->foreignUuid('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['box_id', 'status']);
        });
        DB::statement('create sequence if not exists box_incident_number_seq owned by box_incidents.reference');
    }

    public function down(): void
    {
        DB::statement('drop sequence if exists box_incident_number_seq');
        Schema::dropIfExists('box_incidents');
    }
};
