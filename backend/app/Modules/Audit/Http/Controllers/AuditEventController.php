<?php

namespace App\Modules\Audit\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Http\Resources\AuditEventResource;
use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Audit\Services\AuditActions;
use App\Modules\Audit\Services\AuditChainVerifier;
use App\Modules\Audit\Services\AuditLogger;
use App\Support\Http\ListQuery;
use App\Support\Http\TabularExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Consultation et export du journal d'audit (auditeur, CDC §5.3).
 */
class AuditEventController extends Controller
{
    /** Colonnes parcourues par la recherche libre ?q= (liste et export). */
    private const SEARCHABLE = ['actor_label', 'action', 'object_reference'];

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', AuditEvent::class);

        return response()->json(ListQuery::paginate(
            $request,
            $this->filtered($request),
            AuditEventResource::class,
            sorts: ['occurred_at' => 'seq', 'actor' => 'actor_label', 'action' => 'action'],
            searchable: self::SEARCHABLE,
            defaultSort: '-occurred_at',
        ));
    }

    /**
     * Export CSV du journal filtré (mêmes filtres que la liste, ordre chronologique), lui-même journalisé.
     * Exige la consultation du journal et le droit d'export.
     */
    public function export(Request $request, AuditLogger $audit): Response
    {
        $this->authorize('viewAny', AuditEvent::class);
        abort_unless((bool) $request->user()?->can('export.run'), 403);

        $query = $this->filtered($request);
        ListQuery::search($request, $query, self::SEARCHABLE);
        $events = $query->orderBy('seq')->get();
        $audit->record('audit.export', 'report', context: ['lignes' => $events->count()], objectReference: 'audit');

        return TabularExport::download($request, 'journal-audit', ['Date', 'Utilisateur', 'Action', 'Objet', 'Référence', 'Résultat', 'IP', 'Empreinte'],
            $events->map(fn (AuditEvent $event) => [
                $event->occurred_at->toIso8601ZuluString(), $event->actor_label, AuditActions::label($event->action),
                $event->object_type, $event->object_reference, $event->result, $event->ip, $event->hash,
            ]), 'Journal');
    }

    /** Listes des filtres disponibles (actions et auteurs présents dans le journal). */
    public function facets(): JsonResponse
    {
        $this->authorize('viewAny', AuditEvent::class);

        $actions = AuditEvent::query()->distinct()->orderBy('action')->pluck('action')
            ->map(fn (string $a) => ['value' => $a, 'label' => AuditActions::label($a)]);
        $actors = AuditEvent::query()->distinct()->orderBy('actor_label')->pluck('actor_label');
        $types = AuditEvent::query()->whereNotNull('object_type')->distinct()->orderBy('object_type')->pluck('object_type');

        return response()->json(['data' => ['actors' => $actors, 'actions' => $actions->sortBy('label')->values(), 'object_types' => $types]]);
    }

    public function verify(AuditChainVerifier $verifier, AuditLogger $audit): JsonResponse
    {
        $this->authorize('viewAny', AuditEvent::class);

        $result = $verifier->verify();
        $audit->record('audit.verify', 'audit', $result['valid'] ? AuditEvent::RESULT_SUCCESS : AuditEvent::RESULT_FAILURE, ['verifies' => (string) $result['checked']]);

        return response()->json(['data' => [
            'ok' => $result['valid'],
            'checked' => $result['checked'],
            'last_hash' => AuditEvent::query()->orderByDesc('seq')->value('hash'),
            'verified_at' => now()->utc()->toIso8601ZuluString(),
            'broken_at' => $result['broken_at'],
            'reason' => $result['reason'],
        ]]);
    }

    /**
     * Filtres communs à la liste et à l'export (la recherche ?q= est appliquée à part).
     *
     * @return Builder<AuditEvent>
     */
    private function filtered(Request $request): Builder
    {
        $request->validate([
            'action' => ['nullable', 'string', 'max:60'],
            'actor' => ['nullable', 'string', 'max:60'],
            'result' => ['nullable', 'in:succes,echec,refuse'],
            'object_type' => ['nullable', 'string', 'max:40'],
            'object_reference' => ['nullable', 'string', 'max:80'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        return AuditEvent::query()
            ->when($request->query('action'), fn ($q, $v) => $q->where('action', $v))
            ->when($request->query('actor'), fn ($q, $v) => $q->where('actor_label', $v))
            ->when($request->query('result'), fn ($q, $v) => $q->where('result', $v))
            ->when($request->query('object_type'), fn ($q, $v) => $q->where('object_type', $v))
            ->when($request->query('object_reference'), fn ($q, $v) => $q->where('object_reference', $v))
            ->when($request->query('from'), fn ($q, $v) => $q->where('occurred_at', '>=', $v))
            ->when($request->query('to'), fn ($q, $v) => $q->where('occurred_at', '<', now()->parse((string) $v)->addDay()));
    }
}
