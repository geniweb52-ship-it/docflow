<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Propositions d'élimination (RET-003 à RET-005) : éléments échus proposés, deux validations
 * distinctes, bordereau puis constat de destruction. Les libellés des éléments sont figés.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('disposals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('reference', 20)->unique();
            $table->string('title', 200);
            $table->string('status', 16)->default('en_validation')->index();
            $table->unsignedTinyInteger('required_approvals')->default(2);
            $table->timestamp('executed_at')->nullable();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('disposal_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('disposal_id')->constrained('disposals')->cascadeOnDelete();
            $table->string('object_type', 12);
            $table->uuid('object_id');
            $table->string('reference', 40);
            $table->string('title', 250);
            $table->string('service', 80);
            $table->date('due_at');
            $table->timestamps();
            $table->index(['object_type', 'object_id']);
        });

        Schema::create('disposal_approvals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('disposal_id')->constrained('disposals')->cascadeOnDelete();
            $table->foreignUuid('approver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('decision', 10);
            $table->string('comment', 500);
            $table->timestamp('decided_at');
            $table->timestamps();
            $table->unique(['disposal_id', 'approver_id']);
        });

        DB::statement('create sequence if not exists disposal_number_seq owned by disposals.reference');
    }

    public function down(): void
    {
        Schema::dropIfExists('disposal_approvals');
        Schema::dropIfExists('disposal_items');
        Schema::dropIfExists('disposals');
    }
};
