<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Registre des déplacements de boîtes (PHY-005) : jamais modifié ni supprimé.
 * Les libellés d'origine et de destination sont figés au moment du déplacement.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('movements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('box_id')->constrained('boxes')->restrictOnDelete();
            $table->foreignUuid('from_location_id')->constrained('locations')->restrictOnDelete();
            $table->foreignUuid('to_location_id')->constrained('locations')->restrictOnDelete();
            $table->string('from_label', 200);
            $table->string('to_label', 200);
            $table->string('reason', 200);
            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('moved_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('movements');
    }
};
