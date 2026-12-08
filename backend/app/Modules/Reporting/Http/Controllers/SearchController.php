<?php

namespace App\Modules\Reporting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Identity\Models\User;
use App\Modules\Reporting\Services\SearchEngine;
use App\Support\Http\TabularExport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Recherche unifiée (GET /search, CDC §5.3 SRH-001 à SRH-004) et son export CSV (GET /reports/search/export).
 * Les résultats et les facettes sont restreints au périmètre de l'utilisateur par SearchEngine.
 */
class SearchController extends Controller
{
    private const MAX_PER_PAGE = 100;

    /** Plafond de l'export : au-delà, l'utilisateur doit affiner sa recherche. */
    private const MAX_EXPORT = 5000;

    public function __construct(private readonly SearchEngine $engine) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('search.use');
        $filters = $this->filters($request);
        /** @var User $user */
        $user = $request->user();

        $started = hrtime(true);
        $result = $this->engine->search(
            $user,
            $filters,
            max(1, (int) $request->query('page', '1')),
            min(self::MAX_PER_PAGE, max(1, (int) $request->query('per_page', '20'))),
        );
        $result['meta']['took_ms'] = (int) round((hrtime(true) - $started) / 1_000_000);

        return response()->json($result);
    }

    public function export(Request $request, AuditLogger $audit): Response
    {
        $this->authorize('search.use');
        abort_unless((bool) $request->user()?->can('export.run'), 403);
        $filters = $this->filters($request);
        /** @var User $user */
        $user = $request->user();

        $hits = $this->engine->all($user, $filters, self::MAX_EXPORT);
        $audit->record('export.run', 'report', context: ['export' => 'recherche', 'lignes' => count($hits)], objectReference: 'recherche');

        return TabularExport::download($request, 'recherche', ['Type', 'Référence', 'Intitulé', 'Service', 'Date', 'Support'],
            array_map(fn (array $hit) => [$hit['kind_label'], $hit['reference'], $hit['title'], $hit['service'], $hit['date_label'], $hit['support_label']], $hits),
            'Recherche');
    }

    /**
     * @return array{q: string, type: list<string>, service: list<string>, support: list<string>, confidentiality: list<string>, status: list<string>, author: list<string>, location: list<string>, from: int|null, to: int|null, ocr: bool, sort: string}
     */
    private function filters(Request $request): array
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:200'],
            'type' => ['nullable', 'array', 'max:20'],
            'type.*' => ['string', 'max:20'],
            'service' => ['nullable', 'array', 'max:20'],
            'service.*' => ['string', 'max:10'],
            'support' => ['nullable', 'array'],
            'support.*' => ['in:numerique,papier'],
            'confidentiality' => ['nullable', 'array', 'max:10'],
            'confidentiality.*' => ['string', 'max:20'],
            'status' => ['nullable', 'array', 'max:20'],
            'status.*' => ['string', 'max:30'],
            'author' => ['nullable', 'array', 'max:20'],
            'author.*' => ['uuid'],
            'location' => ['nullable', 'array', 'max:20'],
            'location.*' => ['uuid'],
            'from' => ['nullable', 'integer', 'between:1900,2100'],
            'to' => ['nullable', 'integer', 'between:1900,2100'],
            'ocr' => ['nullable', 'in:0,1'],
            'sort' => ['nullable', 'in:pertinence,date,-date,reference'],
        ]);

        return [
            'q' => trim((string) $request->query('q', '')),
            'type' => $this->values($request, 'type'),
            'service' => $this->values($request, 'service'),
            'support' => $this->values($request, 'support'),
            'confidentiality' => $this->values($request, 'confidentiality'),
            'status' => $this->values($request, 'status'),
            'author' => $this->values($request, 'author'),
            'location' => $this->values($request, 'location'),
            'from' => $request->filled('from') ? (int) $request->query('from') : null,
            'to' => $request->filled('to') ? (int) $request->query('to') : null,
            'ocr' => $request->query('ocr') === '1',
            'sort' => (string) $request->query('sort', 'pertinence'),
        ];
    }

    /**
     * Valeurs cochées d'une facette (paramètre de liste type[]=…).
     *
     * @return list<string>
     */
    private function values(Request $request, string $key): array
    {
        return array_values(array_map(strval(...), (array) $request->query($key, [])));
    }
}
