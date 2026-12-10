<?php

namespace App\Modules\Archives\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Archives\Http\Requests\StoreLocationRequest;
use App\Modules\Archives\Http\Requests\UpdateLocationRequest;
use App\Modules\Archives\Models\Location;
use App\Modules\Archives\Services\LocationTree;
use App\Modules\Audit\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Arborescence du Store (PHY-001) : lecture complète, création d'un niveau, modification.
 * Toute création ou modification est journalisée.
 */
class LocationController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): JsonResponse
    {
        $this->authorize('viewAny', Location::class);

        return response()->json(['data' => (new LocationTree)->all()]);
    }

    public function store(StoreLocationRequest $request): JsonResponse
    {
        $data = $request->validated();
        $type = (string) $request->childType();

        $location = DB::transaction(function () use ($data, $type) {
            $location = Location::query()->create([
                'parent_id' => $data['parent_id'] ?? null,
                'type' => $type,
                'code' => $data['code'],
                'label' => $data['label'],
                'capacity' => $type === Location::TYPE_SHELF ? $data['capacity'] : null,
            ]);
            $this->audit->record('location.create', $location, context: ['type' => $type, 'libelle' => $location->label]);

            return $location;
        });

        return response()->json(['data' => (new LocationTree)->find($location->id)], 201);
    }

    public function update(UpdateLocationRequest $request, Location $location): JsonResponse
    {
        $data = $request->validated();
        if (! $location->isShelf()) {
            unset($data['capacity']);
        }

        DB::transaction(function () use ($location, $data) {
            $location->fill($data);
            if ($location->isDirty()) {
                $changes = $location->getDirty();
                $location->save();
                $this->audit->record('location.update', $location, context: array_map(fn ($v) => (string) $v, $changes));
            }
        });

        return response()->json(['data' => (new LocationTree)->find($location->id)]);
    }
}
