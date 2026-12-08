<?php

namespace App\Modules\Retention\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Identity\Models\User;
use App\Modules\Retention\Models\RetentionRule;
use App\Modules\Retention\Services\RetentionSchedule;
use App\Support\Http\TabularExport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

/**
 * Référentiel de conservation et échéancier (RET-001, RET-002).
 */
class RetentionController extends Controller
{
    private const SORTS = ['due_at', 'reference', 'service'];

    private const DUE_FILTERS = [
        'scope' => ['nullable', 'in:echues,a_venir'],
        'sort' => ['nullable', 'string', 'max:20'],
        'q' => ['nullable', 'string', 'max:100'],
    ];

    private const DISPOSITION_LABELS = [
        RetentionRule::DISPOSITION_ELIMINATION => 'Élimination',
        RetentionRule::DISPOSITION_CONSERVATION => 'Conservation définitive',
        RetentionRule::DISPOSITION_REVIEW => 'Tri',
    ];

    public function rules(Request $request): JsonResponse
    {
        abort_unless((bool) $request->user()?->can('retention.view'), 403);
        $rules = RetentionRule::query()->withCount('documentTypes')->orderBy('category')->get()->map(fn (RetentionRule $r) => self::rule($r));

        return response()->json(['data' => $rules->values()]);
    }

    /** @return array{id: string, category: string, duration_months: int, trigger_event: string, final_disposition: string, approved_by: string, approved_at: string, document_types_count: int} */
    public static function rule(RetentionRule $r): array
    {
        return [
            'id' => $r->id,
            'category' => $r->category,
            'duration_months' => $r->duration_months,
            'trigger_event' => $r->trigger_event,
            'final_disposition' => $r->final_disposition,
            'approved_by' => $r->approved_by,
            'approved_at' => $r->approved_at->toIso8601ZuluString(),
            'document_types_count' => (int) ($r->getAttributes()['document_types_count'] ?? $r->documentTypes()->count()),
        ];
    }

    /** Échéances atteintes (« echues ») ou à venir (« a_venir »), paginées comme les autres listes. */
    public function due(Request $request, RetentionSchedule $schedule): JsonResponse
    {
        abort_unless((bool) $request->user()?->can('retention.view'), 403);
        $request->validate([
            ...self::DUE_FILTERS,
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $rows = $this->dueRows($request, $schedule);

        $perPage = (int) $request->query('per_page', 25);
        $page = (int) $request->query('page', 1);
        $total = $rows->count();

        return response()->json([
            'data' => $rows->forPage($page, $perPage)->map(fn (array $i) => [
                'id' => $i['id'],
                'object_type' => $i['object_type'],
                'reference' => $i['reference'],
                'title' => $i['title'],
                'service' => $i['service'],
                'rule' => $i['rule'],
                'due_at' => $i['due_at']->toIso8601ZuluString(),
                'final_disposition' => $i['final_disposition'],
                'legal_hold' => $i['legal_hold'],
                'in_proposal' => $i['in_proposal'],
            ])->values(),
            'meta' => ['page' => $page, 'per_page' => $perPage, 'total' => $total, 'last_page' => max(1, (int) ceil($total / $perPage))],
        ]);
    }

    /** Rapport des échéances (CDC §4.13), mêmes filtres que la liste, CSV ou XLSX. Journalisé. */
    public function exportDue(Request $request, RetentionSchedule $schedule, AuditLogger $audit): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->can('retention.view') && $user->can('export.run'), 403);
        $request->validate(self::DUE_FILTERS);
        $rows = $this->dueRows($request, $schedule);
        $scope = $request->query('scope', 'echues') === 'echues' ? 'echues' : 'a_venir';
        $audit->record('export.run', 'report', context: ['export' => "échéances ({$scope})", 'lignes' => $rows->count(), 'format' => $request->query('format') === 'xlsx' ? 'xlsx' : 'csv'], objectReference: 'échéances');

        return TabularExport::download($request, "echeances-{$scope}", ['Référence', 'Nature', 'Intitulé', 'Service', 'Règle', 'Échéance', 'Sort final', 'Gel juridique', 'Déjà proposé'],
            $rows->map(fn (array $i) => [
                $i['reference'], $i['object_type'] === 'box' ? 'Boîte' : 'Document', $i['title'], $i['service'], $i['rule'],
                TabularExport::date($i['due_at']), self::DISPOSITION_LABELS[$i['final_disposition']] ?? $i['final_disposition'],
                $i['legal_hold'] ? 'Oui' : 'Non', $i['in_proposal'] ? 'Oui' : 'Non',
            ]), 'Échéances');
    }

    /**
     * Échéances du périmètre filtrées (portée, texte) et triées.
     *
     * @return Collection<int, array{id: string, object_type: string, object_id: string, reference: string, title: string, service: string, rule: string, due_at: Carbon, final_disposition: string, legal_hold: bool, in_proposal: bool}>
     */
    private function dueRows(Request $request, RetentionSchedule $schedule): Collection
    {
        /** @var User $user */
        $user = $request->user();
        $now = Carbon::now();
        $past = $request->query('scope', 'echues') === 'echues';
        $q = mb_strtolower(trim((string) $request->query('q')));

        $rows = collect($schedule->itemsFor($user))
            ->filter(fn (array $i) => $past ? $i['due_at']->lte($now) : $i['due_at']->gt($now))
            ->filter(fn (array $i) => $q === '' || str_contains(mb_strtolower("{$i['reference']} {$i['title']} {$i['service']} {$i['rule']}"), $q));

        $sort = (string) $request->query('sort', 'due_at');
        $key = ltrim($sort, '-');
        $key = in_array($key, self::SORTS, true) ? $key : 'due_at';

        return $rows->sortBy(fn (array $i) => $key === 'due_at' ? $i['due_at']->getTimestamp() : mb_strtolower($i[$key]), SORT_REGULAR, str_starts_with($sort, '-'))->values();
    }
}
