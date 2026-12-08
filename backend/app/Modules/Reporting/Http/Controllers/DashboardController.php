<?php

namespace App\Modules\Reporting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Audit\Services\AuditActions;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Identity\Models\User;
use App\Modules\Reporting\Services\DashboardMetrics;
use App\Support\Http\TabularExport;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tableau de bord (GET /reports/dashboard, CDC §4.1 et §5.3) et son export CSV (GET /reports/dashboard/export).
 *
 * Indicateurs, activité, répartitions, occupation du Store et éléments à traiter : DashboardMetrics, dans le
 * périmètre de l'utilisateur, filtrables par période, service et type documentaire. L'activité récente vient du
 * journal d'audit : tout le journal pour les comptes `audit.view`, ses propres actions pour les autres.
 */
class DashboardController extends Controller
{
    /** @var array<string, array{label: string, days: int|null}> */
    private const PERIODS = [
        '7j' => ['label' => '7 derniers jours', 'days' => 7],
        '30j' => ['label' => '30 derniers jours', 'days' => 30],
        'mois' => ['label' => 'Ce mois-ci', 'days' => null],
        '90j' => ['label' => '90 derniers jours', 'days' => 90],
    ];

    public function __invoke(Request $request, DashboardMetrics $metrics): JsonResponse
    {
        $this->authorize('dashboard.view');

        return response()->json($this->build($request, $metrics));
    }

    /** Export des indicateurs affichés, avec les mêmes filtres ; réservé à `export.run` et journalisé. */
    public function export(Request $request, DashboardMetrics $metrics, AuditLogger $audit): Response
    {
        $this->authorize('dashboard.view');
        abort_unless((bool) $request->user()?->can('export.run'), 403);

        $data = $this->build($request, $metrics);
        $audit->record('export.run', 'report', context: ['export' => 'tableau_de_bord', 'periode' => $data['period']['key'], 'service' => $data['filters']['service'] ?? 'tous', 'type' => $data['filters']['type'] ?? 'tous'], objectReference: 'tableau de bord');

        $rows = [
            ['Tableau de bord DocFlow', $data['site_label'], $data['generated_at']],
            ['Période', $data['period']['label'], substr($data['period']['from'], 0, 10).' → '.substr($data['period']['to'], 0, 10)],
            ['Filtre service', $data['filters']['service'] ?? 'Tous', ''],
            ['Filtre type documentaire', $data['filters']['type'] ?? 'Tous', ''],
            [],
            ['Indicateurs clés', 'Valeur', 'Évolution sur la période (%)'],
            ['Boîtes', $data['kpis']['boxes']['value'], $data['kpis']['boxes']['delta_pct'] ?? ''],
            ['Dossiers', $data['kpis']['folders']['value'], $data['kpis']['folders']['delta_pct'] ?? ''],
            ['Documents numériques', $data['kpis']['documents']['value'], $data['kpis']['documents']['delta_pct'] ?? ''],
            ['Documents en quarantaine', $data['kpis']['documents']['quarantined'], ''],
            ['Volume des fichiers (octets)', $data['kpis']['documents']['size_bytes'], ''],
            ['Prêts en cours', $data['kpis']['loans']['value'], ''],
            ['Prêts en retard', $data['kpis']['loans']['overdue'], ''],
        ];
        $section = function (string $title, array $items, string $label, string $count) use (&$rows): void {
            $rows[] = [];
            $rows[] = [$title, 'Nombre', ''];
            foreach ($items as $item) {
                $rows[] = [$item[$label], $item[$count], ''];
            }
        };
        $section('Répartition par service', $data['by_service'], 'service', 'count');
        $section('Documents par type', $data['volumes']['by_type'], 'label', 'count');
        $section('Documents par statut', $data['volumes']['by_status'], 'label', 'count');
        $section('Par confidentialité', $data['volumes']['by_confidentiality'], 'label', 'count');
        if ($data['storage'] !== null) {
            $rows[] = [];
            $rows[] = ['Occupation du Store', 'Boîtes / capacité', 'Dossiers'];
            foreach ($data['storage'] as $zone) {
                $rows[] = [$zone['label'], $zone['boxes'].' / '.($zone['capacity'] ?? '—'), $zone['folders']];
                foreach ($zone['rows'] as $row) {
                    $rows[] = ['  '.$row['label'], $row['boxes'].' / '.($row['capacity'] ?? '—'), $row['folders']];
                }
            }
        }
        $section('Tâches en attente', $data['pending'], 'label', 'count');
        $rows[] = [];
        $rows[] = ['Activité par jour', 'Entrées', 'Consultations', 'Mouvements'];
        foreach ($data['activity_series'] as $day) {
            $rows[] = [$day['date'], $day['entrees'], $day['consultations'], $day['mouvements']];
        }

        $header = array_shift($rows);

        return TabularExport::download($request, 'tableau-de-bord', $header, $rows, 'Tableau de bord');
    }

    /** @return array<string, mixed> */
    private function build(Request $request, DashboardMetrics $metrics): array
    {
        // Codes de service et de type en majuscules, comme en base (ex. « ctr » → « CTR »)
        foreach (['service', 'type'] as $field) {
            if (is_string($request->query($field))) {
                $request->merge([$field => strtoupper((string) $request->query($field))]);
            }
        }
        $request->validate([
            'period' => ['nullable', 'in:'.implode(',', array_keys(self::PERIODS))],
            'service' => ['nullable', 'string', 'max:10', 'exists:services,code'],
            'type' => ['nullable', 'string', 'max:20', 'exists:document_types,code'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $key = (string) $request->query('period', 'mois');
        $period = self::PERIODS[$key];
        $service = $request->filled('service') ? (string) $request->input('service') : null;
        $type = $request->filled('type') ? (string) $request->input('type') : null;
        $metrics = $metrics->forFilters($service, $type);

        $to = CarbonImmutable::now('UTC');
        $from = $period['days'] === null ? $to->startOfMonth() : $to->startOfDay()->subDays($period['days'] - 1);
        $days = (int) $from->diffInDays($to->startOfDay()) + 1;

        $seeAll = $user->can('audit.view');
        $recent = AuditEvent::query()
            ->when(! $seeAll, fn ($q) => $q->where('actor_id', $user->id))
            ->where(fn ($q) => $q->whereNull('object_type')->orWhere('object_type', '!=', 'session'))
            ->orderByDesc('seq')
            ->limit(6)
            ->get()
            ->map(fn (AuditEvent $e) => [
                'id' => $e->id,
                'occurred_at' => $e->occurred_at->utc()->toIso8601ZuluString(),
                'object_type' => (string) $e->object_type,
                'action_label' => AuditActions::label($e->action),
                'element' => $e->object_reference,
                'actor' => $e->actor_label,
                'status' => match ($e->result) {
                    'succes' => ['label' => 'Effectué', 'tone' => 'success'],
                    'refuse' => ['label' => 'Refusé', 'tone' => 'danger'],
                    default => ['label' => 'Échec', 'tone' => 'danger'],
                },
            ]);

        return [
            'generated_at' => $to->toIso8601ZuluString(),
            'site_label' => config('docflow.site_label'),
            'period' => [
                'key' => $key,
                'label' => $period['label'],
                'from' => $from->toIso8601ZuluString(),
                'to' => $to->toIso8601ZuluString(),
                'previous_label' => $period['days'] === null ? 'vs même période du mois précédent' : "vs {$days} jours précédents",
            ],
            'filters' => ['service' => $service, 'type' => $type],
            'kpis' => $metrics->kpis($user, $from, $to),
            'activity_series' => $metrics->activity($user, $from, $to),
            'by_service' => $metrics->byService($user),
            'volumes' => $metrics->volumes($user),
            'storage' => $metrics->storage($user),
            'pending' => $metrics->pending($user),
            'overdue' => $metrics->overdue($user),
            'recent' => $recent->values(),
            'system' => $user->can('admin.access') || $seeAll ? $this->system() : null,
        ];
    }

    /** @return array{api_ok: bool, last_backup_at: null, disk_used_bytes: int, disk_total_bytes: int} */
    private function system(): array
    {
        $total = (int) (@disk_total_space(storage_path()) ?: 0);
        $free = (int) (@disk_free_space(storage_path()) ?: 0);

        // Les sauvegardes sont pilotées hors application (docs/exploitation.md) : pas encore remontées ici.
        return ['api_ok' => true, 'last_backup_at' => null, 'disk_used_bytes' => max(0, $total - $free), 'disk_total_bytes' => max(1, $total)];
    }
}
