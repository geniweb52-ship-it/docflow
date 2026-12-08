<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Partage interne (GED-005), commentaires sur les documents (§4.5) et préférence de notification par courriel.
 * Un partage donne une consultation seule et datée ; il se retire, il ne se supprime pas (traçabilité).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_shares', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('document_id')->constrained('documents')->cascadeOnDelete();
            $table->foreignUuid('recipient_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('shared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('message', 500)->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->foreignUuid('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['recipient_id', 'expires_at']);
            $table->index(['document_id', 'recipient_id']);
        });

        Schema::create('document_comments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('document_id')->constrained('documents')->cascadeOnDelete();
            $table->foreignUuid('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
            $table->index(['document_id', 'created_at']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('email_notifications')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('email_notifications'));
        Schema::dropIfExists('document_comments');
        Schema::dropIfExists('document_shares');
    }
};
