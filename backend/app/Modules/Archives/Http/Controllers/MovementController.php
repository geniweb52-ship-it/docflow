<?php

namespace App\Modules\Archives\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Archives\Http\Requests\StoreMovementRequest;
use App\Modules\Archives\Http\Resources\MovementResource;
use App\Modules\Archives\Models\Box;
use App\Modules\Archives\Models\Location;
use App\Modules\Archives\Models\Movement;
use App\Modules\Archives\Services\LocationTree;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Identity\Models\User;
use App\Support\Http\ListQuery;
use App\Support\Http\Problem;
use App\Support\Http\TabularExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Déplacements de boîtes (PHY-005) : registre consultable et déplacement par scan.
 * Le registre ne montre que les boîtes du périmètre de l'utilisateur.
 */
class MovementController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): JsonResponse
    {
        abort_unless((bool) $request->user()?->can('movement.create'), 403);
        /** @var User $user */
        $user = $request->user();

        $query = Movement::query()->with(['box', 'actor'])
            ->whereHas('box', fn (Builder $q) => $q->visibleTo($user));

        return response()->json(ListQuery::paginate(
            $request,
            $query,
            MovementResource::class,
            sorts: ['moved_at' => 'moved_at'],
            searchable: ['from_label', 'to_label', 'reason'],
            defaultSort: '-moved_at',
        ));
    }

    /**
     * Rapport des mouvements (CDC §4.13), CSV ou XLSX : boîtes du périmètre, filtrables par période (dates locales
     * incluses), type et texte. Journalisé.
     */
    public function export(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->can('movement.create') && $user->can('export.run'), 403);
        $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'in:'.implode(',', array_keys(Movement::TYPES))],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $tz = (string) config('app.timezone');
        $q = trim((string) $request->query('q'));

        $movements = Movement::query()->with(['box.service', 'actor'])
            ->whereHas('box', fn (Builder $b) => $b->visibleTo($user))
            ->when($request->query('type'), fn (Builder $b, $type) => $b->where('movement_type', $type))
            ->when($request->query('from'), fn (Builder $b, $from) => $b->where('moved_at', '>=', Carbon::parse((string) $from, $tz)->startOfDay()))
            ->when($request->query('to'), fn (Builder $b, $to) => $b->where('moved_at', '<=', Carbon::parse((string) $to, $tz)->endOfDay()))
            ->when($q !== '', fn (Builder $b) => $b->where(fn (Builder $w) => $w->whereLike('from_label', "%{$q}%")->orWhereLike('to_label', "%{$q}%")->orWhereLike('reason', "%{$q}%")))
            ->orderBy('moved_at')->get();

        $this->audit->record('export.run', 'report', context: ['export' => 'mouvements', 'lignes' => $movements->count(), 'format' => $request->query('format') === 'xlsx' ? 'xlsx' : 'csv'], objectReference: 'mouvements');

        return TabularExport::download($request, 'mouvements', ['Date', 'Boîte', 'Service', 'Type', 'De', 'Vers', 'Motif', 'Par'],
            $movements->map(fn (Movement $m) => [
                TabularExport::dateTime($m->moved_at), $m->box->reference, $m->box->service->name, Movement::TYPES[$m->movement_type] ?? $m->movement_type,
                $m->from_label, $m->to_label, $m->reason, $m->actor->name ?? '—',
            ]), 'Mouvements');
    }

    public function store(StoreMovementRequest $request): JsonResponse
    {
        $data = $request->validated();
        /** @var User $user */
        $user = $request->user();

        if ($data['object_type'] === 'folder') {
            return Problem::invalid(['object_id' => ['Le déplacement d’un dossier seul n’est pas prévu en V1 : déplacez sa boîte.']]);
        }
        $box = Box::query()->find($data['object_id']);
        abort_if($box === null || ! $box->isVisibleTo($user), 403);

        $result = DB::transaction(function () use ($data, $box, $user) {
            // Verrous : la boîte (deux déplacements simultanés) et la tablette de destination (capacité)
            $box = Box::query()->lockForUpdate()->findOrFail($box->id);
            /** @var Location|null $to */
            $to = Location::query()->lockForUpdate()->where('type', Location::TYPE_SHELF)->where('code', $data['to_location_code'])->first();
            if ($to === null) {
                return Problem::invalid(['to_location_code' => ['Emplacement inconnu.']]);
            }
            if ($to->id === $box->location_id) {
                return Problem::invalid(['to_location_code' => ['Même emplacement.']], 'La boîte est déjà sur cette tablette.');
            }
            if (in_array($box->status, ['bloquee', Box::STATUS_DESTROYED], true)) {
                return Problem::invalid(['object_id' => ['Boîte bloquée.']], 'Cette boîte est bloquée et ne peut pas être déplacée.');
            }
            $present = Box::query()->where('location_id', $to->id)->where('status', '!=', Box::STATUS_DESTROYED)->count();
            if ($present >= (int) $to->capacity) {
                return Problem::invalid(['to_location_code' => ['Tablette pleine.']], "La tablette {$to->code} est pleine.");
            }

            $tree = app(LocationTree::class);
            $movement = Movement::query()->create([
                'box_id' => $box->id,
                'from_location_id' => $box->location_id,
                'to_location_id' => $to->id,
                'from_label' => $tree->pathLabel($box->location_id),
                'to_label' => $tree->pathLabel($to->id),
                'reason' => $data['reason'],
                'movement_type' => $data['movement_type'],
                'actor_id' => $user->id,
                'moved_at' => Carbon::now(),
            ]);
            $box->forceFill(['location_id' => $to->id, 'position' => $present + 1])->save();
            $this->audit->record('movement.create', $box, context: [
                'type' => Movement::TYPES[$movement->movement_type], 'de' => $movement->from_label, 'vers' => $movement->to_label, 'motif' => $movement->reason,
            ]);

            return $movement;
        });

        if ($result instanceof JsonResponse) {
            return $result;
        }
        app()->forgetScopedInstances();

        return (new MovementResource($result->load(['box', 'actor'])))->response()->setStatusCode(201);
    }
}
