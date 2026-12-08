<?php

namespace App\Modules\Reporting\Services;

use App\Modules\Archives\Models\Box;
use App\Modules\Archives\Services\LocationTree;
use App\Modules\Documents\Models\Document;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Recherche plein texte unifiée sur les documents numériques et les dossiers physiques (CDC SRH-001 à SRH-004).
 *
 * 1. Périmètre d'abord (SRH-003) : chaque source est restreinte aux services et niveaux autorisés avant tout
 *    autre filtre ; rien d'interdit n'apparaît, pas même dans les compteurs des facettes.
 * 2. Texte (configuration docflow_fr : racines françaises, sans accent), période, présence d'OCR.
 * 3. Facettes : chacune est comptée avec tous les filtres sauf le sien.
 *
 * @phpstan-type Filters array{q: string, type: list<string>, service: list<string>, support: list<string>, confidentiality: list<string>, status: list<string>, author: list<string>, location: list<string>, from: int|null, to: int|null, ocr: bool, sort: string}
 * @phpstan-type Hit array{id: string, kind: string, kind_label: string, reference: string, title: string, snippet: list<array{text: string, match: bool}>, service: string, date_label: string, support_label: string, confidentiality: string, href: string}
 */
class SearchEngine
{
    public const FACETS = ['type', 'service', 'support', 'confidentiality', 'status', 'location', 'author'];

    /** Colonnes de la vue unifiée qui portent la valeur et le libellé de chaque facette. */
    private const FACET_COLUMNS = [
        'type' => ['type_value', 'type_label'],
        'service' => ['service_code', 'service_name'],
        'support' => ['support', 'support_name'],
        'confidentiality' => ['conf_code', 'conf_label'],
        'status' => ['status_value', 'status_label'],
        'location' => ['zone_id', 'zone_label'],
        'author' => ['author_id', 'author_name'],
    ];

    /** Délimiteurs du surlignage de ts_headline, découpés ensuite en segments (aucun HTML transmis). */
    private const MARK_START = '⟦';

    private const MARK_END = '⟧';

    public function __construct(private readonly LocationTree $tree) {}

    /**
     * @param  Filters  $filters
     * @return array{data: list<Hit>, meta: array{total: int, page: int, last_page: int, facets: array<string, list<array{value: string, label: string, count: int}>>}}
     */
    public function search(User $user, array $filters, int $page, int $perPage): array
    {
        $base = $this->base($user, $filters);

        $facets = [];
        foreach (self::FACETS as $facet) {
            $facets[$facet] = $this->facet(clone $base, $filters, $facet);
        }

        $results = $this->applyFacetFilters(clone $base, $filters);
        $total = (clone $results)->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min($lastPage, max(1, $page));

        return [
            'data' => $this->hits($results, $filters, ($page - 1) * $perPage, $perPage),
            'meta' => ['total' => $total, 'page' => $page, 'last_page' => $lastPage, 'facets' => $facets],
        ];
    }

    /**
     * Tous les résultats filtrés, dans l'ordre demandé (export), bornés à $limit lignes.
     *
     * @param  Filters  $filters
     * @return list<Hit>
     */
    public function all(User $user, array $filters, int $limit): array
    {
        return $this->hits($this->applyFacetFilters($this->base($user, $filters), $filters), $filters, 0, $limit);
    }

    /**
     * Vue unifiée (documents ∪ dossiers) restreinte au périmètre, filtrée par texte, période et OCR.
     *
     * @param  Filters  $filters
     */
    private function base(User $user, array $filters): Builder
    {
        $sources = array_values(array_filter([
            $user->can('document.view') ? $this->documents($user) : null,
            $user->can('box.view') && ! $filters['ocr'] ? $this->folders($user) : null,
        ]));
        if ($sources === []) {
            // Aucune source permise : mêmes colonnes, aucune ligne
            $sources = [$this->documents($user)->whereRaw('false')];
        }
        $union = array_shift($sources);
        foreach ($sources as $source) {
            $union->unionAll($source);
        }

        $query = DB::query()->fromSub($union, 'hits');
        if ($filters['q'] !== '') {
            $query->where(function (Builder $w) use ($filters) {
                if ($this->hasTerms($filters['q'])) {
                    $w->whereRaw("search_vector @@ websearch_to_tsquery('docflow_fr', ?)", [$filters['q']]);
                }
                // Une référence saisie telle quelle (« DCS-CTR-2026 ») est trouvée par préfixe
                $w->orWhereRaw('upper(reference) like ?', [mb_strtoupper(addcslashes($filters['q'], '%_\\')).'%']);
            });
        }
        if ($filters['from'] !== null) {
            $query->where('year_to', '>=', $filters['from']);
        }
        if ($filters['to'] !== null) {
            $query->where('year_from', '<=', $filters['to']);
        }
        if ($filters['ocr']) {
            $query->where('ocr', true);
        }

        return $query;
    }

    /** Documents consultables : périmètre, et ni en quarantaine antivirus ni bloqués. */
    private function documents(User $user): Builder
    {
        return Document::query()->visibleTo($user)
            ->whereIn('documents.status', [Document::STATUS_DRAFT, Document::STATUS_VALID, 'archive'])
            ->join('document_types', 'document_types.id', '=', 'documents.document_type_id')
            ->join('services', 'services.id', '=', 'documents.service_id')
            ->join('confidentiality_levels', 'confidentiality_levels.id', '=', 'documents.confidentiality_level_id')
            ->leftJoin('document_versions as current', fn ($j) => $j->on('current.document_id', '=', 'documents.id')->where('current.is_current', true))
            ->leftJoin('users as author', 'author.id', '=', 'documents.created_by')
            ->leftJoin('folders as doc_folder', 'doc_folder.id', '=', 'documents.folder_id')
            ->leftJoin('boxes as doc_box', 'doc_box.id', '=', 'doc_folder.box_id')
            ->tap(fn ($q) => $this->joinZone($q, 'doc_box.location_id'))
            ->selectRaw(<<<'SQL'
                documents.id, 'document' as source, document_types.code as type_value, document_types.label as type_label,
                documents.reference, documents.title, services.code as service_code, services.name as service_name,
                'numerique' as support, 'Numérique' as support_name,
                confidentiality_levels.code as conf_code, confidentiality_levels.label as conf_label,
                extract(year from documents.document_date)::int as year_from, extract(year from documents.document_date)::int as year_to,
                documents.document_date as sort_date, coalesce(current.ocr_status = 'termine', false) as ocr,
                (select count(*) from document_versions v where v.document_id = documents.id)::int as versions,
                doc_box.location_id as location_id, doc_box.reference as box_reference,
                case documents.status when 'brouillon' then 'doc_brouillon' when 'valide' then 'doc_valide' else 'doc_archive' end as status_value,
                case documents.status when 'brouillon' then 'Document brouillon' when 'valide' then 'Document validé' else 'Document archivé' end as status_label,
                zone.id as zone_id, case when zone.id is null then null else 'Zone ' || zone.code end as zone_label,
                author.id as author_id, author.name as author_name,
                documents.search_vector,
                concat_ws(' · ', document_types.label, (select string_agg(m.value, ' · ') from jsonb_each_text(case when jsonb_typeof(documents.metadata) = 'object' then documents.metadata else '{}'::jsonb end) m), left(documents.ocr_text, 20000)) as body
            SQL)
            ->toBase();
    }

    /** Dossiers des boîtes non éliminées, dans le périmètre : service de la boîte, niveau du dossier lui-même. */
    private function folders(User $user): Builder
    {
        return DB::table('folders')
            ->join('boxes', 'boxes.id', '=', 'folders.box_id')
            ->join('services', 'services.id', '=', 'boxes.service_id')
            ->join('confidentiality_levels', 'confidentiality_levels.id', '=', 'folders.confidentiality_level_id')
            ->leftJoin('users as author', 'author.id', '=', 'folders.created_by')
            ->tap(fn ($q) => $this->joinZone($q, 'boxes.location_id'))
            ->where('boxes.status', '!=', Box::STATUS_DESTROYED)
            ->whereExists(fn ($q) => $q->select(DB::raw(1))
                ->from('user_scopes')
                ->join('confidentiality_levels as scope_level', 'scope_level.id', '=', 'user_scopes.confidentiality_level_id')
                ->where('user_scopes.user_id', $user->getKey())
                ->whereColumn('user_scopes.service_id', 'boxes.service_id')
                ->whereColumn('confidentiality_levels.rank', '<=', 'scope_level.rank'))
            ->selectRaw(<<<'SQL'
                folders.id, 'dossier' as source, 'dossier_physique' as type_value, 'Dossier physique' as type_label,
                folders.reference, folders.title, services.code as service_code, services.name as service_name,
                'papier' as support, 'Papier, localisé' as support_name,
                confidentiality_levels.code as conf_code, confidentiality_levels.label as conf_label,
                extract(year from boxes.date_from)::int as year_from, extract(year from boxes.date_to)::int as year_to,
                boxes.date_to as sort_date, false as ocr, 0 as versions,
                boxes.location_id as location_id, boxes.reference as box_reference,
                'boite_' || boxes.status as status_value,
                case boxes.status when 'disponible' then 'Boîte disponible' when 'prete' then 'Boîte prêtée' when 'en_transfert' then 'Boîte en transfert' when 'bloquee' then 'Boîte bloquée' else 'Boîte : ' || boxes.status end as status_label,
                zone.id as zone_id, case when zone.id is null then null else 'Zone ' || zone.code end as zone_label,
                author.id as author_id, author.name as author_name,
                folders.search_vector,
                concat_ws(' · ', boxes.title, nullif(folders.dates_label, '')) as body
            SQL);
    }

    /**
     * Zone de rangement d'une tablette : tablette → travée → rayonnage → zone (profondeur fixe du Store, PHY-001).
     * Jointures externes : un document sans dossier physique n'a pas de zone.
     *
     * @template TModel of Model
     *
     * @param  Builder|EloquentBuilder<TModel>  $query
     */
    private function joinZone(Builder|EloquentBuilder $query, string $shelfColumn): void
    {
        $query->leftJoin('locations as shelf', 'shelf.id', '=', $shelfColumn)
            ->leftJoin('locations as bay', 'bay.id', '=', 'shelf.parent_id')
            ->leftJoin('locations as rack', 'rack.id', '=', 'bay.parent_id')
            ->leftJoin('locations as zone', fn ($j) => $j->on('zone.id', '=', 'rack.parent_id')->where('zone.type', 'zone'));
    }

    /** @param  Filters  $filters */
    private function applyFacetFilters(Builder $query, array $filters, ?string $except = null): Builder
    {
        foreach (self::FACET_COLUMNS as $facet => [$column]) {
            if ($facet !== $except && $filters[$facet] !== []) {
                $query->whereIn($column, $filters[$facet]);
            }
        }

        return $query;
    }

    /**
     * @param  Filters  $filters
     * @return list<array{value: string, label: string, count: int}>
     */
    private function facet(Builder $query, array $filters, string $facet): array
    {
        [$value, $label] = self::FACET_COLUMNS[$facet];
        $buckets = $this->applyFacetFilters($query, $filters, $facet)
            ->whereNotNull($value)
            ->selectRaw("{$value} as value, {$label} as label, count(*) as count")
            ->groupBy($value, $label)
            ->orderByDesc('count')->orderBy($label)
            ->get()
            ->map(fn (object $b) => ['value' => (string) $b->value, 'label' => (string) $b->label, 'count' => (int) $b->count])
            ->all();

        // Une valeur cochée reste affichée (à 0) pour pouvoir la décocher
        $present = array_column($buckets, 'value');
        foreach ($filters[$facet] as $selected) {
            if (! in_array($selected, $present, true)) {
                $buckets[] = ['value' => $selected, 'label' => $selected, 'count' => 0];
            }
        }

        return $buckets;
    }

    /**
     * @param  Filters  $filters
     * @return list<Hit>
     */
    private function hits(Builder $query, array $filters, int $offset, int $limit): array
    {
        $terms = $filters['q'] !== '' && $this->hasTerms($filters['q']);
        $query->select(['id', 'source', 'type_value', 'type_label', 'reference', 'title', 'service_name', 'conf_code', 'sort_date', 'year_from', 'year_to', 'ocr', 'versions', 'location_id', 'box_reference']);

        if ($terms) {
            // Quelques fragments autour des mots trouvés : le texte OCR peut faire des dizaines de pages
            $options = 'StartSel='.self::MARK_START.', StopSel='.self::MARK_END.', MaxFragments=2, MaxWords=30, MinWords=12, FragmentDelimiter=" … "';
            $query->selectRaw("ts_headline('docflow_fr', body, websearch_to_tsquery('docflow_fr', ?), ?) as snippet", [$filters['q'], $options]);
        } else {
            $query->selectRaw('left(body, 280) as snippet');
        }

        match ($filters['sort']) {
            '-date' => $query->orderByDesc('sort_date'),
            'date' => $query->orderBy('sort_date'),
            'reference' => $query->orderBy('reference'),
            default => $terms
                ? $query->orderByRaw("ts_rank(search_vector, websearch_to_tsquery('docflow_fr', ?)) desc", [$filters['q']])->orderByDesc('sort_date')
                : $query->orderByDesc('sort_date'),
        };
        $rows = $query->orderBy('id')->offset($offset)->limit($limit)->get();

        return $rows->map(fn (object $row) => $this->hit($row))->values()->all();
    }

    /** @return Hit */
    private function hit(object $row): array
    {
        $isDocument = $row->source === 'document';
        $date = Carbon::parse((string) $row->sort_date);

        return [
            'id' => (string) $row->id,
            'kind' => $isDocument ? strtolower((string) $row->type_value) : 'dossier_physique',
            'kind_label' => (string) $row->type_label,
            'reference' => (string) $row->reference,
            'title' => (string) $row->title,
            'snippet' => $this->segments((string) $row->snippet),
            'service' => (string) $row->service_name,
            'date_label' => $isDocument
                ? 'Daté du '.$date->format('d/m/Y')
                : ((int) $row->year_from === (int) $row->year_to ? (string) $row->year_from : "{$row->year_from}–{$row->year_to}"),
            'support_label' => $isDocument
                ? 'Numérique'.((int) $row->versions > 1 ? " · v{$row->versions}" : '').($row->ocr ? ' · OCR' : '')
                : 'Papier · '.$this->tree->pathLabel((string) $row->location_id).' › '.$row->box_reference,
            'confidentiality' => (string) $row->conf_code,
            'href' => $isDocument ? "/documents/{$row->id}" : "/archives/dossiers/{$row->id}",
        ];
    }

    /** @return list<array{text: string, match: bool}> */
    private function segments(string $headline): array
    {
        $segments = [];
        $parts = preg_split('/('.preg_quote(self::MARK_START, '/').'.*?'.preg_quote(self::MARK_END, '/').')/u', $headline, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($parts as $part) {
            $match = str_starts_with($part, self::MARK_START);
            $segments[] = ['text' => $match ? mb_substr($part, 1, -1) : $part, 'match' => $match];
        }

        return $segments;
    }

    /** Vrai si la saisie contient au moins un mot indexable (pas seulement des mots vides comme « le », « de »). */
    private function hasTerms(string $q): bool
    {
        return (int) DB::scalar("select numnode(websearch_to_tsquery('docflow_fr', ?))", [$q]) > 0;
    }
}
