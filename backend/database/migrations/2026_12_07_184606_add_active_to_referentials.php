<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Désactivation des référentiels (GEN-005) : un service, un type documentaire ou une rubrique désactivés
 * ne sont plus proposés à la saisie mais restent affichés sur les fiches existantes. Rien n'est supprimé.
 */
return new class extends Migration
{
    private const TABLES = ['services', 'document_types', 'classification_nodes'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->boolean('active')->default(true);
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn('active');
            });
        }
    }
};
