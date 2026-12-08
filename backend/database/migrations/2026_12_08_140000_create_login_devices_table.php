<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Appareils connus de chaque compte (CDC §9.1, détection des connexions anormales) : navigateur, système et réseau
 * (/24 en IPv4, /48 en IPv6) de chaque connexion réussie. Une connexion depuis un couple navigateur + réseau
 * jamais vu, ou pas vu depuis longtemps, est signalée à la personne et journalisée.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('login_devices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->char('fingerprint', 64);
            $table->string('device', 60);
            $table->string('network', 50);
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
            $table->unique(['user_id', 'fingerprint']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('login_devices');
    }
};
