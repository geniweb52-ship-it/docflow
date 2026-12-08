<?php

namespace Database\Seeders;

use App\Modules\Classification\Models\ConfidentialityLevel;
use App\Modules\Organization\Models\Service;
use Illuminate\Database\Seeder;

/** Référentiels de base : niveaux de confidentialité et services (données fictives, à remplacer par celles de DCS). */
class ReferenceSeeder extends Seeder
{
    public function run(): void
    {
        $levels = [
            ['public', 'Public', 1, 'Diffusable sans restriction.'],
            ['interne', 'Interne', 2, 'Réservé au personnel de DCS.'],
            ['confidentiel', 'Confidentiel', 3, 'Réservé aux personnes habilitées du service.'],
            ['secret', 'Secret', 4, 'Accès nominatif, consultation journalisée.'],
        ];
        foreach ($levels as [$code, $label, $rank, $description]) {
            ConfidentialityLevel::query()->updateOrCreate(['code' => $code], compact('label', 'rank', 'description'));
        }

        $services = [
            ['ACH', 'Achats', 'Direction administrative et financière'],
            ['CPT', 'Comptabilité', 'Direction administrative et financière'],
            ['DIR', 'Direction', 'Direction générale'],
            ['RH', 'RH', 'Direction des ressources humaines'],
            ['TEC', 'Technique', 'Direction technique'],
            ['QUA', 'Qualité', 'Direction générale'],
            ['ARC', 'Archives', 'Direction administrative et financière'],
        ];
        foreach ($services as [$code, $name, $direction]) {
            Service::query()->updateOrCreate(['code' => $code], compact('name', 'direction'));
        }
    }
}
