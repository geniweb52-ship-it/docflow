<?php

namespace App\Modules\Archives\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Archives\Http\Requests\StoreBoxRequest;
use App\Modules\Archives\Http\Requests\StoreFolderRequest;
use App\Modules\Archives\Http\Resources\BoxResource;
use App\Modules\Archives\Http\Resources\BoxSummaryResource;
use App\Modules\Archives\Models\Box;
use App\Modules\Archives\Models\BoxIncident;
use App\Modules\Archives\Models\Folder;
use App\Modules\Archives\Models\Location;
use App\Modules\Archives\Services\LocationTree;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Classification\Models\ConfidentialityLevel;
use App\Modules\Identity\Models\User;
use App\Modules\Organization\Models\Service;
use App\Support\Http\ListQuery;
use App\Support\Http\Problem;
use App\Support\Http\TabularExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Boîtes d'archives (PHY-002) et ajout de dossiers (PHY-003). Le périmètre de l'utilisateur
 * filtre chaque requête avant tout autre critère (SRH-003).
 */
class BoxController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Box::class);
        $this->validateFilters($request);

        return response()->json(ListQuery::paginate(
            $request,
            $this->filtered($request),
            BoxSummaryResource::class,
            sorts: [
                'reference' => 'reference',
                'title' => 'title',
                'date_from' => 'date_from',
                'status' => 'status',
                'updated_at' => 'updated_at',
                'service' => fn (Builder $q, string $dir) => $q->orderBy(Service::query()->select('name')->whereColumn('services.id', 'boxes.service_id'), $dir),
                'location' => fn (Builder $q, string $dir) => $q->orderBy(Location::query()->select('code')->whereColumn('locations.id', 'boxes.location_id'), $dir),
            ],
            searchable: ['reference', 'title', 'typology'],
            defaultSort: 'reference',
        ));
    }

    /** Export CSV de la liste filtrée (séparateur « ; », UTF-8 avec BOM pour Excel). */
    public function export(Request $request): Response
    {
        $this->authorize('viewAny', Box::class);
        abort_unless((bool) $request->user()?->can('export.run'), 403);
        $this->validateFilters($request);

        $boxes = $this->filtered($request)->orderBy('reference')->get();
        $this->audit->record('export.run', 'report', context: ['export' => 'boîtes', 'lignes' => $boxes->count(), 'format' => $request->query('format') === 'xlsx' ? 'xlsx' : 'csv'], objectReference: 'boîtes');
        $tree = app(LocationTree::class);

        return TabularExport::download($request, 'boites', ['Référence', 'Intitulé', 'Service', 'Dates', 'Emplacement', 'Statut', 'Métrage (m)', 'Dossiers'],
            $boxes->map(fn (Box $box) => [
                $box->reference, $box->title, $box->service->name,
                $box->date_from->year === $box->date_to->year ? (string) $box->date_from->year : "{$box->date_from->year}–{$box->date_to->year}",
                $tree->pathLabel($box->location_id), Box::STATUS_LABELS[$box->status] ?? $box->status,
                $box->linear_meters !== null ? (float) $box->linear_meters : null, (int) $box->getAttribute('folders_count'),
            ]), 'Boîtes');
    }

    public function store(StoreBoxRequest $request): JsonResponse
    {
        $data = $request->validated();
        /** @var User $user */
        $user = $request->user();

        $box = DB::transaction(function () use ($data, $user) {
            // Verrou sur la tablette : deux créations simultanées ne peuvent pas dépasser sa capacité
            /** @var Location $shelf */
            $shelf = Location::query()->lockForUpdate()->findOrFail($data['location_id']);
            $present = Box::query()->where('location_id', $shelf->id)->where('status', '!=', Box::STATUS_DESTROYED)->count();
            if ($present >= (int) $shelf->capacity) {
                throw ValidationException::withMessages(['location_id' => 'Cette tablette est pleine.']);
            }
            $number = (int) DB::scalar("select nextval('box_number_seq')");
            $box = Box::query()->create([
                'reference' => Box::referenceFor($shelf, $number),
                'title' => $data['title'],
                'service_id' => $data['service_id'],
                'confidentiality_level_id' => ConfidentialityLevel::query()->where('code', $data['confidentiality'])->value('id'),
                'location_id' => $shelf->id,
                'position' => $present + 1,
                'typology' => $data['typology'] !== '' ? $data['typology'] : 'Non précisée',
                'date_from' => $data['date_from'],
                'date_to' => $data['date_to'],
                'status' => Box::STATUS_AVAILABLE,
                'condition' => $data['condition'] ?? 'Bon',
                'linear_meters' => $data['linear_meters'] ?? null,
                'owner_id' => $user->id,
            ]);
            $this->audit->record('box.create', $box, context: ['emplacement' => $shelf->code, 'intitule' => $box->title]);

            return $box;
        });

        app()->forgetScopedInstances();

        return (new BoxResource($box->load(BoxResource::WITH)))->response()->setStatusCode(201);
    }

    public function show(Box $box): JsonResponse
    {
        $this->authorize('view', $box);

        return (new BoxResource($box->load(BoxResource::WITH)))->response();
    }

    /**
     * Modification de la description d'une boîte (PHY-002). Référence, service, confidentialité et emplacement
     * ne changent pas ici (déplacement : mouvements). Chaque champ modifié est journalisé « ancien → nouveau ».
     */
    public function update(Request $request, Box $box): JsonResponse
    {
        $this->authorize('view', $box);
        abort_unless((bool) $request->user()?->can('box.update'), 403);
        abort_if($box->status === Box::STATUS_DESTROYED, 409, 'Boîte éliminée : sa fiche n’est plus modifiable.');
        $data = $request->validate([
            'title' => ['sometimes', 'string', 'min:5', 'max:200'],
            'typology' => ['sometimes', 'string', 'min:2', 'max:120'],
            'date_from' => ['sometimes', 'date'],
            'date_to' => ['sometimes', 'date'],
            'condition' => ['sometimes', 'string', 'min:2', 'max:30'],
            'linear_meters' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:9999'],
        ], [
            'title.*' => 'Intitulé obligatoire (5 caractères minimum).',
            'linear_meters.*' => 'Métrage invalide (en mètres, ex. 0,12).',
        ]);

        // Dates extrêmes cohérentes, en tenant compte de la valeur déjà enregistrée quand une seule date change
        $from = $data['date_from'] ?? $box->date_from->toDateString();
        $to = $data['date_to'] ?? $box->date_to->toDateString();
        if (Carbon::parse($to)->lt(Carbon::parse($from))) {
            return Problem::invalid(['date_to' => ['La date de fin doit suivre la date de début.']]);
        }

        $labels = ['title' => 'Intitulé', 'typology' => 'Typologie', 'date_from' => 'Date de début', 'date_to' => 'Date de fin', 'condition' => 'État matériel', 'linear_meters' => 'Métrage linéaire (m)'];
        DB::transaction(function () use ($box, $data, $labels) {
            $box->fill($data);
            $changes = [];
            foreach (array_keys($data) as $field) {
                if ($box->isDirty($field)) {
                    $show = fn ($v) => $v instanceof \DateTimeInterface ? $v->format('d/m/Y') : ($v === null || $v === '' ? '—' : (string) $v);
                    $changes[$labels[$field]] = $show($box->getOriginal($field)).' → '.$show($box->getAttribute($field));
                }
            }
            if ($changes === []) {
                return;
            }
            $box->save();
            $this->audit->record('box.update', $box, context: $changes);
        });

        return (new BoxResource($box->fresh(BoxResource::WITH)))->response();
    }

    /**
     * Changement d'état manuel d'une boîte (PHY-008), selon Box::MANUAL_TRANSITIONS. Motif obligatoire et journalisé.
     * « Prêtée » et « éliminée » restent pilotées par les prêts et le sort final.
     */
    public function status(Request $request, Box $box): JsonResponse
    {
        $this->authorize('view', $box);
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->can('box.update'), 403);
        $data = $request->validate([
            'status' => ['required', 'string', 'in:'.implode(',', Box::STATUSES)],
            'reason' => ['required', 'string', 'min:5', 'max:300'],
        ], ['reason.*' => 'Indiquez le motif (5 caractères minimum).']);

        $allowed = Box::MANUAL_TRANSITIONS[$box->status] ?? [];
        $needsApprover = $data['status'] === 'bloquee' || $box->status === 'bloquee';
        if (! in_array($data['status'], $allowed, true)) {
            return Problem::invalid(['status' => ['Transition impossible depuis « '.Box::STATUS_LABELS[$box->status].' ».']]);
        }
        abort_if($needsApprover && ! $user->can('loan.approve'), 403, 'Bloquer ou débloquer une boîte est réservé au responsable des archives.');

        $from = $box->status;
        DB::transaction(function () use ($box, $data, $from) {
            $box->forceFill(['status' => $data['status']])->save();
            $this->audit->record('box.status', $box, context: [
                'état' => Box::STATUS_LABELS[$from].' → '.Box::STATUS_LABELS[$data['status']],
                'motif' => $data['reason'],
            ]);
        });

        return (new BoxResource($box->fresh(BoxResource::WITH)))->response();
    }

    public function storeFolder(StoreFolderRequest $request, Box $box): JsonResponse
    {
        $data = $request->validated();

        $folder = DB::transaction(function () use ($data, $box) {
            $number = (int) DB::scalar("select nextval('folder_number_seq')");
            $folder = Folder::query()->create([
                'box_id' => $box->id,
                'reference' => Folder::referenceFor(Carbon::now()->year, $number),
                'title' => $data['title'],
                'dates_label' => $data['dates_label'] !== '' ? $data['dates_label'] : (string) $box->date_from->year,
                'confidentiality_level_id' => $box->confidentiality_level_id,
            ]);
            $box->touch();
            $this->audit->record('folder.create', $folder, context: ['boite' => $box->reference, 'intitule' => $folder->title]);

            return $folder;
        });

        return response()->json(['data' => ['id' => $folder->id, 'reference' => $folder->reference, 'title' => $folder->title]], 201);
    }

    private function validateFilters(Request $request): void
    {
        $request->validate([
            'service' => ['nullable', 'uuid'],
            'status' => ['nullable', 'in:'.implode(',', Box::STATUSES)],
            'zone' => ['nullable', 'string', 'max:20'],
            'location' => ['nullable', 'uuid'],
            'incident' => ['nullable', 'in:ouvert'],
        ]);
    }

    /** @return Builder<Box> */
    private function filtered(Request $request): Builder
    {
        /** @var User $user */
        $user = $request->user();
        $tree = app(LocationTree::class);

        return Box::query()->visibleTo($user)->with(['service', 'level'])->withCount(['folders', 'incidents as open_incidents_count' => fn (Builder $q) => $q->where('status', BoxIncident::OPEN)])
            ->when($request->query('incident') === 'ouvert', fn (Builder $q) => $q->whereHas('incidents', fn (Builder $i) => $i->where('status', BoxIncident::OPEN)))
            ->when($request->query('service'), fn (Builder $q, $v) => $q->where('service_id', $v))
            ->when($request->query('status'), fn (Builder $q, $v) => $q->where('status', $v))
            ->when($request->query('zone'), fn (Builder $q, $v) => $q->whereIn('location_id', Location::query()->select('id')->where('code', 'like', addcslashes((string) $v, '%_\\').'-%')))
            ->when($request->query('location'), fn (Builder $q, $v) => $q->whereIn('location_id', $tree->subtreeIds((string) $v)));
    }
}
