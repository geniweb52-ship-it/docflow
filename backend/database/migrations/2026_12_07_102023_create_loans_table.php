<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Prêts de boîtes ou de dossiers (PHY-006) : demande → approbation → remise → retour.
 * Le retard n'est pas stocké : un prêt sorti dont l'échéance est passée est « en retard ».
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('reference', 20)->unique();
            $table->foreignUuid('box_id')->constrained('boxes')->restrictOnDelete();
            $table->foreignUuid('folder_id')->nullable()->constrained('folders')->restrictOnDelete();
            $table->foreignUuid('requester_id')->constrained('users')->restrictOnDelete();
            $table->foreignUuid('approver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 500);
            $table->string('status', 12)->index();
            $table->timestamp('requested_at');
            $table->timestamp('out_at')->nullable();
            $table->timestamp('due_at')->index();
            $table->timestamp('returned_at')->nullable();
            $table->string('return_condition', 250)->nullable();
            $table->string('decision_comment', 500)->nullable();
            $table->timestamps();
        });

        DB::statement('create sequence if not exists loan_number_seq owned by loans.reference');
    }

    public function down(): void
    {
        Schema::dropIfExists('loans');
    }
};
