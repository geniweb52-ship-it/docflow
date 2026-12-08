<?php

namespace App\Support\Http;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Pagination, tri et recherche communs à toutes les listes (CDC §5.4) :
 * ?page=&per_page= (100 maximum), ?sort=-created_at, ?q= mots séparés par des espaces.
 * Réponse : { data, meta: { page, per_page, total, last_page } }.
 *
 * Le filtre de périmètre doit être appliqué à $query AVANT l'appel (scope global), pour que
 * même les compteurs n'incluent aucun résultat interdit (SRH-003).
 */
final class ListQuery
{
    public const MAX_PER_PAGE = 100;

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  array<string, string|Closure>  $sorts  clé publique => colonne ou fonction (Builder, 'asc'|'desc')
     * @param  list<string>  $searchable  colonnes parcourues par ?q= (ILIKE, sans accent)
     * @param  class-string<JsonResource>  $resource
     * @return array{data: mixed, meta: array{page: int, per_page: int, total: int, last_page: int}}
     */
    public static function paginate(Request $request, Builder $query, string $resource, array $sorts = [], array $searchable = [], string $defaultSort = '-created_at'): array
    {
        self::search($request, $query, $searchable);

        $sort = (string) $request->query('sort', $defaultSort);
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $key = ltrim($sort, '-');
        $sorter = $sorts[$key] ?? null;
        if ($sorter instanceof Closure) {
            $sorter($query, $direction);
        } elseif (is_string($sorter)) {
            $query->orderBy($sorter, $direction);
        }
        // Ordre stable entre deux pages
        $query->orderBy($query->getModel()->getQualifiedKeyName());

        $perPage = min(self::MAX_PER_PAGE, max(1, (int) $request->query('per_page', '25')));
        $page = max(1, (int) $request->query('page', '1'));
        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        return [
            'data' => $resource::collection($paginator->getCollection())->resolve($request),
            'meta' => [
                'page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => max(1, $paginator->lastPage()),
            ],
        ];
    }

    /**
     * Applique ?q= : chaque mot doit figurer dans l'une des colonnes (ILIKE, sans accent).
     * Utilisée aussi par les exports, qui reprennent les filtres de la liste sans la pagination.
     *
     * @template TSearched of Model
     *
     * @param  Builder<TSearched>  $query
     * @param  list<string>  $searchable
     */
    public static function search(Request $request, Builder $query, array $searchable): void
    {
        $q = trim((string) $request->query('q', ''));
        if ($q === '' || $searchable === []) {
            return;
        }
        foreach (preg_split('/\s+/u', mb_strtolower($q)) ?: [] as $token) {
            $like = '%'.addcslashes($token, '%_\\').'%';
            $query->where(function (Builder $w) use ($searchable, $like) {
                foreach ($searchable as $column) {
                    // unaccent() rend « general » équivalent à « général »
                    $w->orWhereRaw('unaccent(lower('.$w->getQuery()->getGrammar()->wrap($column).')) like unaccent(?)', [$like]);
                }
            });
        }
    }
}
