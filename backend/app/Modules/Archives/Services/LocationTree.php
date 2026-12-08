<?php

namespace App\Modules\Archives\Services;

use App\Modules\Archives\Models\Box;
use App\Modules\Archives\Models\Location;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Arborescence complète du Store, calculée en mémoire (quelques centaines de lignes) :
 * chemin lisible, capacité agrégée et occupation de chaque niveau.
 * Instance unique par requête (voir AppServiceProvider) : à recréer après une écriture.
 */
class LocationTree
{
    /** @var Collection<string, Location> */
    private Collection $byId;

    /**
     * Enfants par identifiant du parent ('' pour la racine).
     *
     * @var array<string, list<Location>>
     */
    private array $childrenOf = [];

    /** @var array<string, string> */
    private array $paths = [];

    /** @var array<string, int> */
    private array $capacities = [];

    /**
     * Nombre de boîtes présentes (non éliminées) par emplacement, niveaux supérieurs compris.
     *
     * @var array<string, int>
     */
    private array $boxCounts = [];

    public function __construct()
    {
        $all = Location::query()->orderBy('code')->get();
        $this->byId = $all->keyBy('id');
        foreach ($all as $location) {
            $this->childrenOf[(string) $location->parent_id][] = $location;
        }

        $perShelf = DB::table('boxes')->where('status', '!=', Box::STATUS_DESTROYED)
            ->groupBy('location_id')->selectRaw('location_id, count(*) as boxes')->pluck('boxes', 'location_id');
        foreach ($perShelf as $locationId => $count) {
            foreach ($this->ancestry((string) $locationId) as $level) {
                $this->boxCounts[$level->id] = ($this->boxCounts[$level->id] ?? 0) + (int) $count;
            }
        }
    }

    /**
     * @return list<array{id: string, parent_id: string|null, type: string, code: string, label: string, path_label: string, capacity: int|null, occupied: int, boxes_count: int}>
     */
    public function all(): array
    {
        return $this->byId->values()->map(fn (Location $l) => $this->payload($l))->all();
    }

    /**
     * @return array{id: string, parent_id: string|null, type: string, code: string, label: string, path_label: string, capacity: int|null, occupied: int, boxes_count: int}
     */
    public function find(string $id): array
    {
        return $this->payload($this->byId->get($id) ?? Location::query()->findOrFail($id));
    }

    public function pathLabel(string $id): string
    {
        $location = $this->byId->get($id);

        return $location !== null ? $this->path($location) : '—';
    }

    /**
     * Du site jusqu'à l'emplacement donné.
     *
     * @return list<Location>
     */
    public function ancestry(string $id): array
    {
        $out = [];
        $current = $this->byId->get($id);
        while ($current !== null) {
            array_unshift($out, $current);
            $current = $current->parent_id !== null ? $this->byId->get($current->parent_id) : null;
        }

        return $out;
    }

    /**
     * Identifiants de l’emplacement et de tous ses descendants.
     *
     * @return list<string>
     */
    public function subtreeIds(string $id): array
    {
        $out = [$id];
        foreach ($this->childrenOf[$id] ?? [] as $child) {
            array_push($out, ...$this->subtreeIds($child->id));
        }

        return $out;
    }

    public function occupied(string $id): int
    {
        return $this->boxCounts[$id] ?? 0;
    }

    /**
     * @return array{id: string, parent_id: string|null, type: string, code: string, label: string, path_label: string, capacity: int|null, occupied: int, boxes_count: int}
     */
    private function payload(Location $l): array
    {
        $capacity = $this->capacity($l);

        return [
            'id' => $l->id,
            'parent_id' => $l->parent_id,
            'type' => $l->type,
            'code' => $l->code,
            'label' => $l->label,
            'path_label' => $this->path($l),
            'capacity' => $l->isShelf() || $capacity > 0 ? $capacity : null,
            'occupied' => $this->occupied($l->id),
            'boxes_count' => $this->occupied($l->id),
        ];
    }

    /** Ex. « Zone A › R03 › T2 » : le chemin part de la zone et ne mentionne pas la travée d'une tablette. */
    private function path(Location $l): string
    {
        if (isset($this->paths[$l->id])) {
            return $this->paths[$l->id];
        }

        $parent = $l->parent_id !== null ? $this->byId->get($l->parent_id) : null;
        if ($l->isShelf() && $parent?->type === 'travee') {
            $parent = $parent->parent_id !== null ? $this->byId->get($parent->parent_id) : null;
        }

        $path = match (true) {
            $l->type === 'zone' => "Zone {$l->code}",
            $parent === null || in_array($parent->type, ['site', 'local'], true) => $l->label,
            default => $this->path($parent).' › '.$l->label,
        };

        return $this->paths[$l->id] = $path;
    }

    private function capacity(Location $l): int
    {
        if ($l->isShelf()) {
            return (int) $l->capacity;
        }

        return $this->capacities[$l->id] ??= array_sum(array_map($this->capacity(...), $this->childrenOf[$l->id] ?? []));
    }
}
