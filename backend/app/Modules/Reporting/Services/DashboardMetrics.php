<?php

namespace App\Modules\Reporting\Services;

use App\Modules\Archives\Models\Box;
use App\Modules\Archives\Models\BoxIncident;
use App\Modules\Archives\Models\Folder;
use App\Modules\Archives\Models\Inventory;
use App\Modules\Archives\Models\Loan;
use App\Modules\Archives\Models\Location;
use App\Modules\Archives\Models\Movement;
use App\Modules\Archives\Services\LocationTree;
use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Models\DocumentVersion;
use App\Modules\Identity\Models\User;
use App\Modules\Retention\Models\Disposal;
use App\Modules\Retention\Models\RetentionRule;
use App\Modules\Retention\Services\RetentionSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Indicateurs du tableau de bord (CDC §4.1), toujours calculés dans le périmètre de l'utilisateur :
 * boîtes, dossiers et documents visibles ; prêts du périmètre pour un valideur, sinon les siens.
 *
 * Filtres facultatifs (forFilters) : un service producteur s'applique aux boîtes, dossiers, documents
 * et prêts ; un type documentaire ne concerne que les documents (une boîte n'a pas de type).
 */
class DashboardMetrics
{
    /** Horizon des échéances de conservation « à venir », comme retention:notify-due. */
    public const DUE_SOON_DAYS = 90;

    public const DOCUMENT_STATUS_LABELS = [
        Document::STATUS_QUARANTINE => 'En quarantaine',
        Document::STATUS_DRAFT => 'Brouillon',
        Document::STATUS_VALID => 'Validé',
        Document::STATUS_BLOCKED => 'Bloqué',
        'archive' => 'Archivé',
    ];

    private ?string $service = null;

    private ?string $type = null;

    public function __construct(private readonly RetentionSchedule $schedule, private readonly LocationTree $tree) {}

    /** Copie filtrée par code de service et code de type documentaire (null : pas de filtre). */
    public function forFilters(?string $service, ?string $type): self
    {
        $copy = clone $this;
        $copy->service = $service !== null && $service !== '' ? strtoupper($service) : null;
        $copy->type = $type !== null && $type !== '' ? strtoupper($type) : null;

        return $copy;
    }

    /**
     * @param  Builder<Box>  $query
     * @return Builder<Box>
     */
    private function filterBoxes(Builder $query): Builder
    {
        return $query->when($this->service, fn (Builder $q, string $code) => $q->whereHas('service', fn (Builder $s) => $s->where('code', $code)));
    }

    /**
     * @param  Builder<Document>  $query
     * @return Builder<Document>
     */
    private function filterDocuments(Builder $query): Builder
    {
        return $query
            ->when($this->service, fn (Builder $q, string $code) => $q->whereHas('service', fn (Builder $s) => $s->where('code', $code)))
            ->when($this->type, fn (Builder $q, string $code) => $q->whereHas('type', fn (Builder $t) => $t->where('code', $code)));
    }

    /**
     * Boîtes visibles et filtrées, éliminées comprises (pour l'activité passée).
     *
     * @param  Builder<Box>  $query
     * @return Builder<Box>
     */
    private function visibleBoxes(Builder $query, User $user): Builder
    {
        return $this->filterBoxes($query->visibleTo($user));
    }

    /** @return Builder<Box> */
    private function boxes(User $user): Builder
    {
        return $this->filterBoxes(Box::query()->visibleTo($user)->where('status', '!=', Box::STATUS_DESTROYED));
    }

    /** @return Builder<Folder> */
    private function folders(User $user): Builder
    {
        return Folder::query()->whereHas('box', fn (Builder $q) => $this->filterBoxes($q->visibleTo($user)->where('status', '!=', Box::STATUS_DESTROYED)));
    }

    /** @return Builder<Document> */
    private function documents(User $user): Builder
    {
        return $this->filterDocuments(Document::query()->visibleTo($user)->where('status', '!=', RetentionSchedule::STATUS_DOCUMENT_ELIMINATED));
    }

    /** @return Builder<Loan> */
    public function loans(User $user): Builder
    {
        $query = $user->can('loan.approve')
            ? Loan::query()->whereHas('box', fn (Builder $q) => $q->visibleTo($user))
            : Loan::query()->where('requester_id', $user->id);

        return $query->when($this->service, fn (Builder $q) => $q->whereHas('box', fn (Builder $b) => $this->filterBoxes($b)));
    }

    /**
     * @return array{boxes: array{value: int, delta_pct: float|null}, folders: array{value: int, delta_pct: float|null}, documents: array{value: int, delta_pct: float|null, quarantined: int, size_bytes: int}, loans: array{value: int, overdue: int}}
     */
    public function kpis(User $user, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return [
            'boxes' => ['value' => $this->boxes($user)->count(), 'delta_pct' => $this->delta($this->boxes($user), $from, $to)],
            'folders' => ['value' => $this->folders($user)->count(), 'delta_pct' => $this->delta($this->folders($user), $from, $to)],
            'documents' => [
                'value' => $this->documents($user)->count(),
                'delta_pct' => $this->delta($this->documents($user), $from, $to),
                'quarantined' => $this->documents($user)->where('status', Document::STATUS_QUARANTINE)->count(),
                'size_bytes' => (int) DocumentVersion::query()->whereIn('document_id', $this->documents($user)->select('documents.id'))->sum('size'),
            ],
            'loans' => [
                'value' => $this->loans($user)->where('status', Loan::OUT)->count(),
                'overdue' => $this->loans($user)->overdue()->count(),
            ],
        ];
    }

    /**
     * Entrées de la période comparées à celles de la période précédente de même durée, en % (null sans base).
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     */
    private function delta(Builder $query, CarbonImmutable $from, CarbonImmutable $to): ?float
    {
        $previousFrom = $from->subSeconds((int) $from->diffInSeconds($to));
        $current = (clone $query)->whereBetween('created_at', [$from, $to])->count();
        $previous = (clone $query)->where('created_at', '>=', $previousFrom)->where('created_at', '<', $from)->count();

        return $previous === 0 ? null : round(($current - $previous) / $previous * 100, 1);
    }

    /**
     * Une entrée par jour : entrées (boîtes, dossiers, documents créés), consultations (fiches confidentielles
     * ouvertes, téléchargements) et mouvements de boîtes, dans le périmètre.
     *
     * @return list<array{date: string, entrees: int, consultations: int, mouvements: int}>
     */
    public function activity(User $user, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $visibleBoxes = fn (Builder $q): Builder => $this->visibleBoxes($q, $user);
        $visibleDocuments = $this->filterDocuments(Document::query()->visibleTo($user));
        $entrySources = [
            $this->perDay($this->type === null ? $visibleBoxes(Box::query()) : Box::query()->whereRaw('false'), 'created_at', $from, $to),
            $this->perDay($this->type === null ? Folder::query()->whereHas('box', $visibleBoxes) : Folder::query()->whereRaw('false'), 'created_at', $from, $to),
            $this->perDay(clone $visibleDocuments, 'created_at', $from, $to),
        ];
        $views = $this->perDay(
            AuditEvent::query()->whereIn('action', ['document.view', 'document.download'])
                ->where('object_type', 'document')
                ->whereIn('object_id', (clone $visibleDocuments)->select('documents.id')),
            'occurred_at', $from, $to,
        );
        $moves = $this->perDay(
            $this->type === null ? Movement::query()->whereHas('box', $visibleBoxes) : Movement::query()->whereRaw('false'),
            'moved_at', $from, $to,
        );

        $series = [];
        $days = (int) $from->startOfDay()->diffInDays($to->startOfDay()) + 1;
        for ($k = 0; $k < $days; $k++) {
            $date = $from->startOfDay()->addDays($k)->toDateString();
            $series[] = [
                'date' => $date,
                'entrees' => array_sum(array_map(fn (Collection $source) => $source[$date] ?? 0, $entrySources)),
                'consultations' => (int) ($views[$date] ?? 0),
                'mouvements' => (int) ($moves[$date] ?? 0),
            ];
        }

        return $series;
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Collection<string, int>
     */
    private function perDay(Builder $query, string $column, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $table = $query->getModel()->getTable();

        /** @var Collection<string, int> */
        return $query->toBase()
            ->whereBetween("{$table}.{$column}", [$from, $to])
            ->selectRaw("to_char({$table}.{$column} at time zone 'UTC', 'YYYY-MM-DD') as day, count(*) as total")
            ->groupBy('day')
            ->pluck('total', 'day')
            ->map(fn ($total) => (int) $total);
    }

    /**
     * Boîtes (sans filtre de type) et documents par service producteur : les cinq premiers, puis « Autres services ».
     *
     * @return list<array{service: string, count: int}>
     */
    public function byService(User $user): array
    {
        $count = fn (Builder $q, string $table) => $q->toBase()
            ->join('services', 'services.id', '=', "{$table}.service_id")
            ->selectRaw('services.name as service, count(*) as total')
            ->groupBy('services.name')
            ->pluck('total', 'service');

        $sources = $this->type === null ? [$count($this->boxes($user), 'boxes')] : [];
        $sources[] = $count($this->documents($user), 'documents');
        $totals = [];
        foreach ($sources as $rows) {
            foreach ($rows as $service => $total) {
                $totals[$service] = ($totals[$service] ?? 0) + (int) $total;
            }
        }
        arsort($totals);
        $ranked = array_map(fn ($service, $total) => ['service' => (string) $service, 'count' => $total], array_keys($totals), $totals);

        if (count($ranked) <= 6) {
            return $ranked;
        }

        return [...array_slice($ranked, 0, 5), ['service' => 'Autres services', 'count' => array_sum(array_column(array_slice($ranked, 5), 'count'))]];
    }

    /**
     * Volumes de documents par type et par statut, et de boîtes et documents par niveau de confidentialité.
     *
     * @return array{by_type: list<array{key: string, label: string, count: int}>, by_status: list<array{key: string, label: string, count: int}>, by_confidentiality: list<array{key: string, label: string, count: int}>}
     */
    public function volumes(User $user): array
    {
        $byType = $this->documents($user)->toBase()
            ->join('document_types', 'document_types.id', '=', 'documents.document_type_id')
            ->selectRaw('document_types.code as key, document_types.label as label, count(*) as total')
            ->groupBy('document_types.code', 'document_types.label')
            ->orderByDesc('total')->orderBy('document_types.label')
            ->get()
            ->map(fn (object $r) => ['key' => (string) $r->key, 'label' => (string) $r->label, 'count' => (int) $r->total])
            ->all();
        if (count($byType) > 6) {
            $rest = array_slice($byType, 5);
            $byType = [...array_slice($byType, 0, 5), ['key' => 'autres', 'label' => 'Autres types', 'count' => array_sum(array_column($rest, 'count'))]];
        }

        $statusCounts = $this->documents($user)->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $byStatus = [];
        foreach (self::DOCUMENT_STATUS_LABELS as $key => $label) {
            if ((int) ($statusCounts[$key] ?? 0) > 0) {
                $byStatus[] = ['key' => $key, 'label' => $label, 'count' => (int) $statusCounts[$key]];
            }
        }

        $level = fn (Builder $q, string $table) => $q->toBase()
            ->join('confidentiality_levels', 'confidentiality_levels.id', '=', "{$table}.confidentiality_level_id")
            ->selectRaw('confidentiality_levels.code as key, count(*) as total')
            ->groupBy('confidentiality_levels.code')
            ->pluck('total', 'key');
        $levelSources = $this->type === null ? [$level($this->boxes($user), 'boxes')] : [];
        $levelSources[] = $level($this->documents($user), 'documents');
        $byConfidentiality = [];
        foreach (DB::table('confidentiality_levels')->orderBy('rank')->get(['code', 'label']) as $l) {
            $total = array_sum(array_map(fn (Collection $rows) => (int) ($rows[$l->code] ?? 0), $levelSources));
            $byConfidentiality[] = ['key' => (string) $l->code, 'label' => (string) $l->label, 'count' => $total];
        }

        return ['by_type' => $byType, 'by_status' => $byStatus, 'by_confidentiality' => $byConfidentiality];
    }

    /**
     * Occupation physique du Store (§4.1 « archives physiques par site, salle, rayonnage… ») : une ligne par zone,
     * avec le détail de ses rayonnages. Ce sont des volumes physiques : ils ne dépendent ni du périmètre ni des filtres,
     * et ne sont fournis qu'aux comptes qui consultent les emplacements.
     *
     * @return list<array{id: string, label: string, capacity: int|null, boxes: int, folders: int, rows: list<array{id: string, label: string, capacity: int|null, boxes: int, folders: int}>}>|null
     */
    public function storage(User $user): ?array
    {
        if (! $user->can('location.view')) {
            return null;
        }

        $foldersPerShelf = DB::table('folders')->join('boxes', 'boxes.id', '=', 'folders.box_id')
            ->where('boxes.status', '!=', Box::STATUS_DESTROYED)
            ->groupBy('boxes.location_id')->selectRaw('boxes.location_id, count(*) as total')->pluck('total', 'location_id');
        $folders = [];
        foreach ($foldersPerShelf as $shelfId => $total) {
            foreach ($this->tree->ancestry((string) $shelfId) as $level) {
                $folders[$level->id] = ($folders[$level->id] ?? 0) + (int) $total;
            }
        }

        $nodes = collect($this->tree->all());
        $line = fn (array $n) => ['id' => $n['id'], 'label' => $n['path_label'], 'capacity' => $n['capacity'], 'boxes' => $n['occupied'], 'folders' => $folders[$n['id']] ?? 0];

        return $nodes->where('type', 'zone')->values()->map(fn (array $zone) => [
            ...$line($zone),
            'rows' => $nodes->where('type', 'rayonnage')
                ->filter(fn (array $r) => in_array($zone['id'], array_map(fn (Location $l) => $l->id, $this->tree->ancestry($r['id'])), true))
                ->values()->map($line)->all(),
        ])->all();
    }

    /**
     * Éléments à traiter, selon les droits de l'utilisateur.
     *
     * @return list<array{key: string, label: string, count: int, href: string}>
     */
    public function pending(User $user): array
    {
        $pending = [];
        if ($user->can('loan.approve')) {
            $pending[] = ['key' => 'loans', 'label' => 'Demandes de prêt à valider', 'count' => $this->loans($user)->where('status', Loan::REQUESTED)->count(), 'href' => '/archives/prets?tab=demandes'];
        }
        if ($user->can('document.view')) {
            $pending[] = ['key' => 'quarantine', 'label' => 'Dépôts en quarantaine', 'count' => $this->documents($user)->where('status', Document::STATUS_QUARANTINE)->count(), 'href' => '/documents?status=quarantaine'];
            $pending[] = [
                'key' => 'integrity',
                'label' => 'Alertes d’intégrité (fichier altéré)',
                'count' => DocumentVersion::query()->where('is_current', true)->where('integrity_ok', false)
                    ->whereIn('document_id', $this->documents($user)->select('documents.id'))->count(),
                'href' => '/taches',
            ];
        }
        if ($user->can('retention.view')) {
            $now = Carbon::now();
            $soon = $now->copy()->addDays(self::DUE_SOON_DAYS);
            $open = collect($this->schedule->itemsFor($user))->reject(fn (array $i) => $i['in_proposal'] || $i['legal_hold']);
            $pending[] = ['key' => 'retention', 'label' => 'Échéances de conservation atteintes', 'count' => $open->filter(fn (array $i) => $i['due_at']->lte($now))->count(), 'href' => '/conservation'];
            $pending[] = [
                'key' => 'retention_soon',
                'label' => 'Échéances de conservation dans les '.self::DUE_SOON_DAYS.' jours',
                'count' => $open->filter(fn (array $i) => $i['due_at']->gt($now) && $i['due_at']->lte($soon) && $i['final_disposition'] !== RetentionRule::DISPOSITION_CONSERVATION)->count(),
                'href' => '/conservation',
            ];
            $pending[] = ['key' => 'disposals', 'label' => 'Éliminations à valider', 'count' => Disposal::query()->where('status', Disposal::PENDING)->count(), 'href' => '/conservation?tab=propositions'];
        }
        if ($user->can('box.update')) {
            $pending[] = [
                'key' => 'incidents',
                'label' => 'Incidents matériels ouverts',
                'count' => BoxIncident::query()->where('status', BoxIncident::OPEN)->whereIn('box_id', $this->boxes($user)->select('boxes.id'))->count(),
                'href' => '/archives/boites?incident=ouvert',
            ];
        }
        if ($user->can('inventory.view')) {
            $pending[] = ['key' => 'inventory', 'label' => 'Inventaires en cours', 'count' => Inventory::query()->where('status', Inventory::OPEN)->count(), 'href' => '/archives/inventaires'];
        }

        return $pending;
    }

    /** @return array{count: int, oldest_days: int|null, href: string} */
    public function overdue(User $user): array
    {
        $oldest = $this->loans($user)->overdue()->min('due_at');

        return [
            'count' => $this->loans($user)->overdue()->count(),
            'oldest_days' => $oldest === null ? null : (int) Carbon::parse($oldest)->diffInDays(Carbon::now()),
            'href' => $user->can('loan.approve') ? '/archives/prets?tab=retard' : '/archives/prets?tab=miennes',
        ];
    }
}
