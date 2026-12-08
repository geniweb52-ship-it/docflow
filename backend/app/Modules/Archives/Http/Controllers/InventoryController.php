<?php

namespace App\Modules\Archives\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Archives\Http\Requests\StoreInventoryFindingRequest;
use App\Modules\Archives\Http\Resources\InventoryResource;
use App\Modules\Archives\Models\Box;
use App\Modules\Archives\Models\Inventory;
use App\Modules\Archives\Models\InventoryFinding;
use App\Modules\Archives\Models\Location;
use App\Modules\Archives\Services\LocationTree;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Identity\Models\User;
use App\Support\Http\ListQuery;
use App\Support\Http\Problem;
use App\Support\Http\TabularExport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Inventaires par zone (PHY-007) : ouverture (liste théorique figée), scans, clôture et rapport d'écarts.
 */
class InventoryController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): JsonResponse
    {
        abort_unless((bool) $request->user()?->can('inventory.view'), 403);

        return response()->json(ListQuery::paginate(
            $request,
            Inventory::query()->withTotals()->with(InventoryResource::WITH),
            InventoryResource::class,
            sorts: ['started_at' => 'started_at', 'reference' => 'reference'],
            searchable: ['reference', 'zone_label'],
            defaultSort: '-started_at',
        ));
    }

    public function store(Request $request, LocationTree $tree): JsonResponse
    {
        abort_unless((bool) $request->user()?->can('inventory.manage'), 403);
        $request->validate(['zone' => ['required', 'string', 'max:20']], ['zone.required' => 'Choisissez une zone.']);

        $result = DB::transaction(function () use ($request, $tree) {
            /** @var Location|null $zone */
            $zone = Location::query()->lockForUpdate()->where('type', 'zone')->where('code', mb_strtoupper((string) $request->input('zone')))->first();
            if ($zone === null) {
                return Problem::invalid(['zone' => ['Choisissez une zone.']]);
            }
            if (Inventory::query()->where('zone_id', $zone->id)->where('status', Inventory::OPEN)->exists()) {
                return Problem::invalid(['zone' => ['Une campagne est déjà en cours sur cette zone.']]);
            }

            $now = Carbon::now();
            $inventory = Inventory::query()->create([
                'reference' => Inventory::referenceFor($now->year, (int) DB::scalar("select nextval('inventory_number_seq')")),
                'zone_id' => $zone->id,
                'zone_label' => $zone->label,
                'status' => Inventory::OPEN,
                'started_at' => $now,
            ]);
            $boxes = Box::query()->whereIn('location_id', $tree->subtreeIds($zone->id))
                ->where('status', '!=', Box::STATUS_DESTROYED)->orderBy('reference')->get(['id', 'reference', 'title', 'location_id']);
            $inventory->findings()->createMany($boxes->map(fn (Box $box) => [
                'box_id' => $box->id,
                'code' => $box->reference,
                'expected' => true,
                'title' => $box->title,
                'expected_location_id' => $box->location_id,
                'expected_label' => $tree->pathLabel($box->location_id),
                'result' => InventoryFinding::MISSING,
            ])->all());
            $this->audit->record('inventory.create', $inventory, context: ['zone' => $zone->label, 'attendues' => $boxes->count()]);

            return $inventory;
        });

        if ($result instanceof JsonResponse) {
            return $result;
        }

        return $this->detail($result)->setStatusCode(201);
    }

    public function show(Request $request, Inventory $inventory): JsonResponse
    {
        abort_unless((bool) $request->user()?->can('inventory.view'), 403);

        return $this->detail($inventory);
    }

    public function scan(StoreInventoryFindingRequest $request, Inventory $inventory, LocationTree $tree): JsonResponse
    {
        $data = $request->validated();
        /** @var User $user */
        $user = $request->user();

        $shelf = null;
        if ($data['location_code'] !== null) {
            $shelf = Location::query()->where('type', Location::TYPE_SHELF)->where('code', $data['location_code'])->first();
            if ($shelf === null) {
                return Problem::invalid(['location_code' => ['Tablette inconnue.']], 'Tablette inconnue.');
            }
        }

        $result = DB::transaction(function () use ($inventory, $data, $shelf, $tree, $user) {
            $inventory = Inventory::query()->lockForUpdate()->findOrFail($inventory->id);
            if (! $inventory->isOpen()) {
                return Problem::response(409, 'Campagne clôturée', 'Cette campagne est clôturée.');
            }
            $now = Carbon::now();
            $foundLabel = $shelf !== null ? $tree->pathLabel($shelf->id) : null;

            /** @var InventoryFinding|null $finding */
            $finding = $inventory->findings()->where('code', $data['code'])->first();
            if ($finding !== null && $finding->expected) {
                $placed = $shelf === null || $shelf->id === $finding->expected_location_id;
                $finding->fill([
                    'found_location_id' => $shelf->id ?? $finding->expected_location_id,
                    'found_label' => $foundLabel ?? $finding->expected_label,
                    'result' => $placed ? InventoryFinding::CONFORM : InventoryFinding::MISPLACED,
                ]);
            } else {
                // Boîte d'une autre zone (hors place) ou code absent du référentiel (inconnu)
                $box = Box::query()->where('reference', $data['code'])->first();
                $finding ??= new InventoryFinding(['inventory_id' => $inventory->id, 'code' => $data['code']]);
                $finding->fill([
                    'box_id' => $box?->id,
                    'title' => $box?->title,
                    'expected_location_id' => $box?->location_id,
                    'expected_label' => $box !== null ? $tree->pathLabel($box->location_id) : null,
                    'found_location_id' => $shelf?->id,
                    'found_label' => $foundLabel ?? "{$inventory->zone_label} (non précisée)",
                    'result' => $box !== null ? InventoryFinding::MISPLACED : InventoryFinding::UNKNOWN,
                ]);
            }
            $finding->fill(['scanned_at' => $now, 'scanned_by' => $user->id])->save();

            if ($finding->box_id !== null) {
                $this->audit->record('inventory.finding', Box::query()->findOrFail($finding->box_id), context: [
                    'campagne' => $inventory->reference,
                    'resultat' => InventoryFinding::LABELS[$finding->result],
                    'constatee' => $finding->found_label,
                ]);
            }

            return $finding;
        });

        if ($result instanceof JsonResponse) {
            return $result;
        }

        return response()->json(['data' => InventoryResource::finding($result->load('scanner'))], 201);
    }

    public function close(Request $request, Inventory $inventory): JsonResponse
    {
        abort_unless((bool) $request->user()?->can('inventory.manage'), 403);

        $result = DB::transaction(function () use ($inventory) {
            $inventory = Inventory::query()->lockForUpdate()->findOrFail($inventory->id);
            if (! $inventory->isOpen()) {
                return Problem::response(409, 'Campagne clôturée', 'Cette campagne est déjà clôturée.');
            }
            $inventory->update(['status' => Inventory::CLOSED, 'closed_at' => Carbon::now()]);
            $discrepancies = $inventory->findings()->where('result', '!=', InventoryFinding::CONFORM)->count();
            $this->audit->record('inventory.close', $inventory, context: ['ecarts' => $discrepancies]);

            return $inventory;
        });

        if ($result instanceof JsonResponse) {
            return $result;
        }

        return $this->detail($result);
    }

    public function report(Request $request, Inventory $inventory): Response
    {
        abort_unless((bool) $request->user()?->can('inventory.view'), 403);
        $findings = $inventory->findings()->with('scanner')->orderByDesc('expected')->orderBy('code')->get();

        return TabularExport::download($request, "{$inventory->reference}-ecarts", ['Code', 'Intitulé', 'Emplacement théorique', 'Emplacement constaté', 'Résultat', 'Scanné le', 'Par'],
            $findings->map(fn (InventoryFinding $f) => [
                $f->code, $f->title, $f->expected_label, $f->found_label, InventoryFinding::LABELS[$f->result],
                $f->scanned_at?->format('d/m/Y H:i'), $f->scanner?->name,
            ]), 'Écarts');
    }

    private function detail(Inventory $inventory): JsonResponse
    {
        $inventory = Inventory::query()->withTotals()->with([
            ...InventoryResource::WITH,
            'findings' => fn ($q) => $q->with('scanner')->orderByDesc('expected')->orderBy('code'),
        ])->findOrFail($inventory->id);

        return (new InventoryResource($inventory))->response();
    }
}
