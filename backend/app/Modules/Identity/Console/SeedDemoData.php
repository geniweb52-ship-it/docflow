<?php

namespace App\Modules\Identity\Console;

use App\Modules\Archives\Models\Box;
use App\Modules\Audit\Services\AuditLogger;
use Database\Seeders\DemoArchiveSeeder;
use Database\Seeders\DemoDisposalSeeder;
use Database\Seeders\DemoDocumentSeeder;
use Database\Seeders\DemoInventorySeeder;
use Database\Seeders\DemoLoanSeeder;
use Database\Seeders\DemoLocationSeeder;
use Database\Seeders\DemoUserSeeder;
use Illuminate\Console\Command;

/**
 * Charge le jeu de démonstration (CDC §7.1 : données fictives uniquement) sur un serveur de démonstration ou de recette.
 * - Hors développement, il faut DOCFLOW_DEMO_DATA=true : un serveur de production n'en reçoit jamais par erreur.
 * - Sans effet si la base contient déjà des boîtes : on ne mélange pas données fictives et archives existantes.
 * - Hors développement, les personnes fictives sont créées suspendues, avec un mot de passe aléatoire ; le compte
 *   « admin » et les comptes existants ne sont jamais modifiés.
 */
class SeedDemoData extends Command
{
    protected $signature = 'docflow:demo-data';

    protected $description = 'Charge le jeu de données fictif (Store, boîtes, dossiers, prêts, inventaires, documents)';

    public function handle(DemoUserSeeder $people, AuditLogger $audit): int
    {
        $local = app()->environment(['local', 'testing']);
        if (! $local && ! config('docflow.demo_data')) {
            $this->error('Jeu de démonstration désactivé : définissez DOCFLOW_DEMO_DATA=true (serveur de démonstration uniquement).');

            return self::FAILURE;
        }
        if (Box::query()->exists()) {
            $this->info('Des boîtes existent déjà : jeu de démonstration non chargé.');

            return self::SUCCESS;
        }

        $this->info('Chargement du jeu de démonstration…');
        $local ? $people->run() : $people->seedPeopleWithoutAccess();
        foreach ([DemoLocationSeeder::class, DemoArchiveSeeder::class, DemoLoanSeeder::class, DemoInventorySeeder::class, DemoDocumentSeeder::class, DemoDisposalSeeder::class] as $seeder) {
            $this->call('db:seed', ['--class' => $seeder, '--force' => true]);
        }
        $audit->record('demo.seed', null, context: ['boites' => Box::query()->count()], system: true);
        $this->info('Jeu de démonstration chargé : '.Box::query()->count().' boîtes.');

        return self::SUCCESS;
    }
}
