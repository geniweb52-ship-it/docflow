<?php

namespace App\Modules\Archives\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Archives\Models\Box;
use App\Modules\Archives\Models\BoxIncident;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Identity\Models\User;
use App\Support\Http\Problem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Fiches d'incident matériel (PHY-009). Signaler et clore exigent `box.update` sur une boîte du périmètre ;
 * chaque étape est journalisée sur la boîte, donc visible dans son historique.
 */
class BoxIncidentController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function store(Request $request, Box $box): JsonResponse
    {
        $user = $this->editor($request, $box);
        abort_if($box->status === Box::STATUS_DESTROYED, 409, 'Boîte éliminée : aucun incident ne peut y être rattaché.');
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(BoxIncident::TYPES))],
            'severity' => ['required', Rule::in(array_keys(BoxIncident::SEVERITIES))],
            'description' => ['required', 'string', 'min:5', 'max:2000'],
            'immediate_action' => ['nullable', 'string', 'max:1000'],
            'folder_id' => ['nullable', 'uuid', Rule::exists('folders', 'id')->where('box_id', $box->id)],
        ], [
            'type.*' => 'Choisissez la nature de l’incident.',
            'severity.*' => 'Choisissez la gravité.',
            'description.*' => 'Décrivez l’incident (5 caractères minimum).',
            'folder_id.*' => 'Ce dossier n’appartient pas à la boîte.',
        ]);

        $incident = DB::transaction(function () use ($box, $data, $user) {
            $now = Carbon::now();
            $incident = BoxIncident::query()->create([
                ...$data,
                'reference' => BoxIncident::referenceFor($now->year, (int) DB::scalar("select nextval('box_incident_number_seq')")),
                'box_id' => $box->id,
                'status' => BoxIncident::OPEN,
                'reported_by' => $user->id,
                'reported_at' => $now,
            ]);
            $box->touch();
            $this->audit->record('box.incident', $box, context: [
                'fiche' => $incident->reference,
                'nature' => BoxIncident::TYPES[$incident->type],
                'gravité' => BoxIncident::SEVERITIES[$incident->severity],
                'description' => mb_strimwidth($incident->description, 0, 200, '…'),
            ]);

            return $incident;
        });

        return response()->json(['data' => $incident->load(['folder', 'reporter'])->toApi()], 201);
    }

    public function resolve(Request $request, BoxIncident $incident): JsonResponse
    {
        $box = $incident->box;
        $user = $this->editor($request, $box);
        if ($incident->status !== BoxIncident::OPEN) {
            return Problem::response(409, 'Fiche déjà close', 'Cet incident a déjà été traité.');
        }
        $data = $request->validate(
            ['resolution' => ['required', 'string', 'min:5', 'max:2000']],
            ['resolution.*' => 'Indiquez la mesure prise (5 caractères minimum).'],
        );

        DB::transaction(function () use ($incident, $box, $data, $user) {
            $incident->update([
                'status' => BoxIncident::RESOLVED,
                'resolution' => $data['resolution'],
                'resolved_by' => $user->id,
                'resolved_at' => Carbon::now(),
            ]);
            $box->touch();
            $this->audit->record('box.incident_resolved', $box, context: [
                'fiche' => $incident->reference,
                'mesure' => mb_strimwidth($data['resolution'], 0, 200, '…'),
            ]);
        });

        return response()->json(['data' => $incident->fresh(['folder', 'reporter', 'resolver'])?->toApi()]);
    }

    private function editor(Request $request, Box $box): User
    {
        $this->authorize('view', $box);
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->can('box.update'), 403);

        return $user;
    }
}
