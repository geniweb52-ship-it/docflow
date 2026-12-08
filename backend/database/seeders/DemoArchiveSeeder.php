<?php

namespace Database\Seeders;

use App\Modules\Archives\Models\Box;
use App\Modules\Archives\Models\Folder;
use App\Modules\Archives\Models\Location;
use App\Modules\Classification\Models\ConfidentialityLevel;
use App\Modules\Identity\Models\User;
use App\Modules\Organization\Models\Service;
use App\Modules\Retention\Models\RetentionRule;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Archives de démonstration (fictives) : référentiel de conservation, 200 boîtes et 1 000 dossiers
 * répartis sur le Store de DemoLocationSeeder. Tirage déterministe ; ne fait rien si des boîtes existent.
 */
class DemoArchiveSeeder extends Seeder
{
    /** catégorie, durée (mois), évènement déclencheur, sort final */
    private const RULES = [
        ['Contrats fournisseurs', 120, 'Fin du contrat', 'tri'],
        ['Pièces comptables', 120, 'Clôture de l’exercice', 'elimination'],
        ['Factures fournisseurs', 120, 'Clôture de l’exercice', 'elimination'],
        ['Dossiers du personnel', 600, 'Départ de l’agent', 'conservation'],
        ['Courrier courant', 60, 'Date de réception', 'elimination'],
        ['Certificats qualité', 180, 'Fin de validité', 'tri'],
    ];

    /** Par service : intitulé de boîte, typologie, classement, règle, intitulés de dossiers. */
    private const THEMES = [
        'ACH' => ['Contrats fournisseurs', 'Contrats et avenants', '2.1 Contrats fournisseurs', 'Contrats fournisseurs', ['Emballages — contrat cadre et avenants', 'Transport et logistique', 'Maintenance des équipements', 'Fournitures de bureau', 'Matières premières — fournisseurs locaux']],
        'CPT' => ['Factures fournisseurs', 'Pièces comptables', '3.2 Factures fournisseurs', 'Factures fournisseurs', ['Factures fournisseurs T1', 'Factures fournisseurs T2', 'Factures fournisseurs T3', 'Factures fournisseurs T4', 'Relevés bancaires']],
        'DIR' => ['Direction — décisions et courrier', 'Décisions et procès-verbaux', '1.1 Gouvernance et décisions', 'Courrier courant', ['Procès-verbaux du comité de direction', 'Notes de service', 'Courrier arrivé', 'Courrier départ', 'Rapports d’activité']],
        'RH' => ['Dossiers du personnel', 'Dossiers du personnel', '4.1 Dossiers du personnel', 'Dossiers du personnel', ['Dossiers individuels A–D', 'Dossiers individuels E–L', 'Dossiers individuels M–R', 'Dossiers individuels S–Z', 'Contrats de travail']],
        'TEC' => ['Marchés et travaux', 'Marchés de travaux', '5.2 Marchés de travaux', 'Contrats fournisseurs', ['Marchés travaux — usine', 'Plans et schémas', 'Rapports d’intervention', 'Réception des ouvrages', 'Garanties']],
        'QUA' => ['Qualité — certificats et audits', 'Certificats et audits', '5.1 Certificats qualité', 'Certificats qualité', ['Certificats qualité', 'Audits internes', 'Non-conformités', 'Analyses laboratoire', 'Fiches de données de sécurité']],
    ];

    /** Services rangés dans chaque zone (zone A plus remplie que la zone D). */
    private const ZONE_SERVICES = ['A' => ['ACH', 'DIR'], 'B' => ['CPT', 'RH'], 'C' => ['TEC', 'QUA', 'ACH'], 'D' => ['TEC']];

    public function run(): void
    {
        foreach (self::RULES as [$category, $months, $trigger, $disposition]) {
            RetentionRule::query()->updateOrCreate(['category' => $category], [
                'duration_months' => $months, 'trigger_event' => $trigger, 'final_disposition' => $disposition,
                'approved_by' => 'Direction générale', 'approved_at' => '2026-06-12 10:00:00',
            ]);
        }

        if (Box::query()->exists()) {
            return;
        }

        mt_srand(2026);
        $rules = RetentionRule::query()->pluck('id', 'category');
        $services = Service::query()->pluck('id', 'code');
        $levels = ConfidentialityLevel::query()->pluck('id', 'code');
        $owners = User::query()->whereIn('username', ['a.ndiaye', 'o.gueye'])->pluck('id')->all();
        $shelves = Location::query()->where('type', Location::TYPE_SHELF)->orderBy('code')->get()->groupBy(fn (Location $l) => explode('-', $l->code)[0]);
        $fill = [];

        DB::transaction(function () use ($rules, $services, $levels, $owners, $shelves, &$fill) {
            for ($i = 1; $i <= 200; $i++) {
                $roll = mt_rand(0, 99);
                $zone = $roll < 42 ? 'A' : ($roll < 75 ? 'B' : ($roll < 95 ? 'C' : 'D'));
                $free = $shelves[$zone]->filter(fn (Location $s) => ($fill[$s->id] ?? 0) < $s->capacity - 1)->values();
                $shelf = $free->isNotEmpty() ? $free[mt_rand(0, $free->count() - 1)] : $shelves[$zone][0];
                $fill[$shelf->id] = ($fill[$shelf->id] ?? 0) + 1;

                $zoneServices = self::ZONE_SERVICES[$zone];
                $service = $zoneServices[mt_rand(0, count($zoneServices) - 1)];
                [$boxTitle, $typology, $classification, $rule, $folderTitles] = self::THEMES[$service];
                $year = 2011 + mt_rand(0, 13);
                $level = $service === 'RH' || $i % 13 === 0 ? 'confidentiel' : 'interne';
                $created = Carbon::parse('2026-12-01')->subDays(400 + mt_rand(0, 600));
                $number = (int) DB::scalar("select nextval('box_number_seq')");

                $box = new Box([
                    'reference' => Box::referenceFor($shelf, $number),
                    'title' => "{$boxTitle} — {$year}",
                    'service_id' => $services[$service],
                    'confidentiality_level_id' => $levels[$level],
                    'retention_rule_id' => $rules[$rule],
                    'location_id' => $shelf->id,
                    'position' => $fill[$shelf->id],
                    'typology' => $typology,
                    'classification' => $classification,
                    'date_from' => "{$year}-01-02",
                    'date_to' => "{$year}-12-27",
                    'status' => $i % 41 === 0 ? 'bloquee' : ($i % 29 === 0 ? 'en_transfert' : Box::STATUS_AVAILABLE),
                    'condition' => $i % 17 === 0 ? 'Moyen' : 'Bon',
                    'owner_id' => $owners !== [] ? $owners[$i % count($owners)] : null,
                ]);
                $box->forceFill(['created_at' => $created, 'updated_at' => $created->copy()->addDays(mt_rand(0, 300))])->save();

                foreach ($folderTitles as $title) {
                    $folderNumber = (int) DB::scalar("select nextval('folder_number_seq')");
                    $folder = new Folder([
                        'box_id' => $box->id,
                        'reference' => Folder::referenceFor($year, $folderNumber),
                        'title' => "{$title} {$year}",
                        'dates_label' => "01–12/{$year}",
                        'digitized_pages' => mt_rand(0, 99) > 55 ? 10 + mt_rand(0, 199) : null,
                        'confidentiality_level_id' => $levels[$level],
                    ]);
                    $folder->forceFill(['created_at' => $created, 'updated_at' => $created])->save();
                }
            }
        });
    }
}
