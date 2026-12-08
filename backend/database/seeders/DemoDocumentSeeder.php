<?php

namespace Database\Seeders;

use App\Modules\Archives\Models\Folder;
use App\Modules\Classification\Models\ClassificationNode;
use App\Modules\Classification\Models\ConfidentialityLevel;
use App\Modules\Classification\Models\DocumentType;
use App\Modules\Documents\Jobs\ProcessDocumentVersion;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Services\DocumentFiles;
use App\Modules\Identity\Models\User;
use App\Modules\Organization\Models\Service;
use App\Modules\Retention\Models\RetentionRule;
use Dompdf\Dompdf;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Plan de classement, types documentaires et documents de démonstration, avec de vrais fichiers PDF
 * (générés) analysés comme un dépôt. Les documents ne sont créés que s'il n'en existe aucun.
 */
class DemoDocumentSeeder extends Seeder
{
    /** code, libellé, code du parent */
    private const CLASSIFICATION = [
        ['1', 'Administration générale', null], ['1.1', 'Gouvernance et décisions', '1'], ['1.2', 'Courrier', '1'],
        ['2', 'Achats et approvisionnements', null], ['2.1', 'Contrats fournisseurs', '2'], ['2.2', 'Commandes', '2'],
        ['3', 'Finances et comptabilité', null], ['3.1', 'Pièces comptables', '3'], ['3.2', 'Factures fournisseurs', '3'],
        ['4', 'Ressources humaines', null], ['4.1', 'Dossiers du personnel', '4'],
        ['5', 'Production et qualité', null], ['5.1', 'Certificats qualité', '5'], ['5.2', 'Marchés de travaux', '5'],
    ];

    /** code, libellé, règle de conservation, rubrique, champs obligatoires [clé, libellé, type] */
    private const TYPES = [
        ['CTR', 'Contrat', 'Contrats fournisseurs', '2.1', [['cocontractant', 'Cocontractant', 'text'], ['date_signature', 'Date de signature', 'date']]],
        ['FAC', 'Facture', 'Factures fournisseurs', '3.2', [['fournisseur', 'Fournisseur', 'text'], ['numero', 'Numéro de facture', 'text'], ['montant_ht', 'Montant HT (FCFA)', 'number']]],
        ['COU', 'Courrier', 'Courrier courant', '1.2', [['expediteur', 'Expéditeur', 'text'], ['date_reception', 'Date de réception', 'date']]],
        ['PV', 'Procès-verbal', 'Courrier courant', '1.1', [['date_reunion', 'Date de la réunion', 'date']]],
        ['CER', 'Certificat', 'Certificats qualité', '5.1', [['organisme', 'Organisme', 'text']]],
    ];

    /** Types déposés par chaque service */
    private const SERVICE_TYPES = ['ACH' => ['CTR', 'COU'], 'CPT' => ['FAC'], 'DIR' => ['PV', 'COU'], 'RH' => ['COU'], 'TEC' => ['CTR', 'PV'], 'QUA' => ['CER']];

    private const SUPPLIERS = ['Sénégal Emballages', 'Transports Diallo', 'Bois du Sahel', 'Chimie Ouest', 'Atlantique Maintenance', 'Papeterie de Dakar'];

    public function run(DocumentFiles $files): void
    {
        $nodes = [];
        foreach (self::CLASSIFICATION as [$code, $label, $parent]) {
            $nodes[$code] = ClassificationNode::query()->updateOrCreate(['code' => $code], ['label' => $label, 'parent_id' => $parent !== null ? $nodes[$parent] : null])->id;
        }
        $rules = RetentionRule::query()->pluck('id', 'category');
        $types = [];
        foreach (self::TYPES as [$code, $label, $rule, $node, $fields]) {
            $types[$code] = DocumentType::query()->updateOrCreate(['code' => $code], [
                'label' => $label,
                'retention_rule_id' => $rules[$rule] ?? null,
                'classification_node_id' => $nodes[$node],
                'required_fields' => array_map(fn (array $f) => ['key' => $f[0], 'label' => $f[1], 'type' => $f[2]], $fields),
            ]);
        }

        if (Document::query()->exists()) {
            return;
        }
        $authors = User::query()->whereIn('username', ['f.sarr', 'k.ba', 'o.gueye', 'a.ndiaye'])->get()->keyBy('username');
        if ($authors->count() < 4) {
            return;
        }
        mt_srand(2027);
        $services = Service::query()->pluck('id', 'code');
        $levels = ConfidentialityLevel::query()->pluck('id', 'code');

        $n = 0;
        foreach (self::SERVICE_TYPES as $serviceCode => $typeCodes) {
            $author = match ($serviceCode) {
                'ACH' => $authors['f.sarr'],
                'CPT' => $authors['k.ba'],
                default => $authors['o.gueye'],
            };
            $folders = Folder::query()->whereHas('box', fn ($q) => $q->where('service_id', $services[$serviceCode]))->orderBy('reference')->limit(20)->get();
            for ($i = 0; $i < 10; $i++) {
                $n++;
                $type = $types[$typeCodes[$i % count($typeCodes)]];
                $date = Carbon::create(2019 + ($i % 7), 1 + ($n % 12), 1 + ($n % 27));
                $metadata = $this->metadata($type->code, $date, $n);
                $title = $this->title($type->code, $metadata, $date);
                $level = $serviceCode === 'RH' ? 'confidentiel' : ($i % 5 === 0 ? 'confidentiel' : 'interne');
                $this->deposit($files, $author, $type, $services[$serviceCode], $levels[$level], $folders[$i * 2] ?? null, $title, $date, $metadata, $n);
            }
        }
    }

    /**
     * @param  array<string, string>  $metadata
     */
    private function deposit(DocumentFiles $files, User $author, DocumentType $type, string $serviceId, string $levelId, ?Folder $folder, string $title, Carbon $date, array $metadata, int $n): void
    {
        $pdf = tempnam(sys_get_temp_dir(), 'docflow');
        file_put_contents((string) $pdf, $this->pdf($title, $type->label, $metadata));

        $version = DB::transaction(function () use ($files, $author, $type, $serviceId, $levelId, $folder, $title, $date, $metadata, $pdf, $n) {
            $document = Document::query()->create([
                'reference' => Document::referenceFor($type->code, $date->year, (int) DB::scalar("select nextval('document_number_seq')")),
                'title' => $title,
                'document_type_id' => $type->id,
                'service_id' => $serviceId,
                'confidentiality_level_id' => $levelId,
                'folder_id' => $folder?->id,
                'status' => Document::STATUS_QUARANTINE,
                'document_date' => $date,
                'metadata' => $metadata,
                'owner_id' => $author->id,
            ]);
            $document->forceFill(['created_by' => $author->id, 'updated_by' => $author->id])->saveQuietly();

            return $files->storeVersion($document, (string) $pdf, sprintf('%s-%03d.pdf', mb_strtolower($type->code), $n), 'Version initiale', $author);
        });
        @unlink((string) $pdf);

        // Même traitement qu'un dépôt : antivirus (pilote configuré) puis sortie de quarantaine
        app()->call([new ProcessDocumentVersion($version->id), 'handle']);
        if ($n % 3 === 0) {
            Document::query()->whereKey($version->document_id)->where('status', Document::STATUS_DRAFT)->update(['status' => Document::STATUS_VALID]);
        }
    }

    /** @return array<string, string> */
    private function metadata(string $type, Carbon $date, int $n): array
    {
        $supplier = self::SUPPLIERS[$n % count(self::SUPPLIERS)];

        return match ($type) {
            'CTR' => ['cocontractant' => $supplier, 'date_signature' => $date->toDateString()],
            'FAC' => ['fournisseur' => $supplier, 'numero' => sprintf('F-%d-%04d', $date->year, 100 + $n), 'montant_ht' => (string) (mt_rand(50, 900) * 10_000)],
            'COU' => ['expediteur' => $supplier, 'date_reception' => $date->toDateString()],
            'PV' => ['date_reunion' => $date->toDateString()],
            default => ['organisme' => ['Bureau Veritas', 'AFNOR', 'SGS'][$n % 3]],
        };
    }

    /** @param  array<string, string>  $metadata */
    private function title(string $type, array $metadata, Carbon $date): string
    {
        return match ($type) {
            'CTR' => "Contrat de fourniture — {$metadata['cocontractant']}",
            'FAC' => "Facture {$metadata['numero']} — {$metadata['fournisseur']}",
            'COU' => "Courrier de {$metadata['expediteur']} du {$date->format('d/m/Y')}",
            'PV' => "Procès-verbal du comité de direction du {$date->format('d/m/Y')}",
            default => "Certificat qualité {$date->year} — {$metadata['organisme']}",
        };
    }

    /** @param  array<string, string>  $metadata */
    private function pdf(string $title, string $type, array $metadata): string
    {
        $rows = implode('', array_map(fn ($k, $v) => '<tr><td>'.e($k).'</td><td>'.e($v).'</td></tr>', array_keys($metadata), $metadata));
        $dompdf = new Dompdf(['isRemoteEnabled' => false, 'defaultFont' => 'DejaVu Sans']);
        $dompdf->loadHtml('<html><body style="font-family: DejaVu Sans; font-size: 12px">'
            .'<h1 style="font-size:18px">'.e($title).'</h1><p>Type : '.e($type).'</p>'
            .'<table border="1" cellpadding="4" style="border-collapse:collapse">'.$rows.'</table>'
            .'<p style="margin-top:40px;color:#888">Document de démonstration DocFlow — aucune donnée réelle de DCS.</p></body></html>');
        $dompdf->render();

        return (string) $dompdf->output();
    }
}
