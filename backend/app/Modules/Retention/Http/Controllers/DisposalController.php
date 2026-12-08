<?php

namespace App\Modules\Retention\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Archives\Models\Box;
use App\Modules\Archives\Models\Folder;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Services\DocumentFiles;
use App\Modules\Identity\Models\User;
use App\Modules\Notification\Support\Recipients;
use App\Modules\Retention\Http\Resources\DisposalResource;
use App\Modules\Retention\Models\Disposal;
use App\Modules\Retention\Models\DisposalApproval;
use App\Modules\Retention\Models\RetentionRule;
use App\Modules\Retention\Notifications\DisposalAwaitingApproval;
use App\Modules\Retention\Notifications\DisposalDecided;
use App\Modules\Retention\Services\RetentionSchedule;
use App\Support\Http\ListQuery;
use App\Support\Http\Problem;
use Dompdf\Dompdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Propositions d'élimination (RET-003 à RET-005) : proposition à partir des échéances atteintes,
 * deux validations distinctes (ni l'auteur, ni deux fois la même personne), bordereau, constat.
 */
class DisposalController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): JsonResponse
    {
        abort_unless((bool) $request->user()?->can('retention.view'), 403);

        return response()->json(ListQuery::paginate(
            $request,
            Disposal::query()->with(DisposalResource::WITH),
            DisposalResource::class,
            sorts: ['created_at' => 'created_at', 'reference' => 'reference'],
            searchable: ['reference', 'title'],
            defaultSort: '-created_at',
        ));
    }

    public function store(Request $request, RetentionSchedule $schedule): JsonResponse
    {
        abort_unless((bool) $request->user()?->can('retention.view'), 403);
        $data = $request->validate([
            'item_ids' => ['required', 'array', 'min:1', 'max:500'],
            'item_ids.*' => ['string', 'max:60'],
            'title' => ['nullable', 'string', 'max:200'],
        ], ['item_ids.required' => 'Sélectionnez au moins un élément.', 'item_ids.min' => 'Sélectionnez au moins un élément.']);
        /** @var User $user */
        $user = $request->user();

        $result = DB::transaction(function () use ($data, $user, $schedule) {
            // Verrou : deux propositions simultanées ne peuvent pas retenir le même élément
            DB::select('select pg_advisory_xact_lock(?)', [4_242_027]);
            $now = Carbon::now();
            $selected = collect($schedule->itemsFor($user))->keyBy('id')->only($data['item_ids']);
            if ($selected->count() !== count(array_unique($data['item_ids']))) {
                return Problem::invalid(['item_ids' => ['Un élément est inconnu ou hors de votre périmètre.']]);
            }
            $errors = match (true) {
                $selected->contains(fn (array $i) => $i['due_at']->gt($now)) => 'Un élément n’a pas encore atteint son échéance.',
                $selected->contains('legal_hold', true) => 'Un élément est sous gel juridique et ne peut pas être éliminé.',
                $selected->contains('final_disposition', RetentionRule::DISPOSITION_CONSERVATION) => 'Un élément relève de la conservation définitive.',
                $selected->contains('in_proposal', true) => 'Un élément figure déjà dans une proposition.',
                default => null,
            };
            if ($errors !== null) {
                return Problem::invalid(['item_ids' => [$errors]], $errors);
            }

            $disposal = Disposal::query()->create([
                'reference' => Disposal::referenceFor($now->year, (int) DB::scalar("select nextval('disposal_number_seq')")),
                'title' => trim((string) ($data['title'] ?? '')) ?: "Élimination — {$selected->count()} éléments",
                'status' => Disposal::PENDING,
                'required_approvals' => 2,
            ]);
            $disposal->items()->createMany($selected->map(fn (array $i) => [
                'object_type' => $i['object_type'],
                'object_id' => $i['object_id'],
                'reference' => $i['reference'],
                'title' => mb_substr($i['title'], 0, 250),
                'service' => $i['service'],
                'due_at' => $i['due_at'],
            ])->values()->all());
            $this->audit->record('disposal.propose', $disposal, context: ['elements' => $selected->count()]);
            foreach (Recipients::withPermission('disposal.approve')->reject(fn (User $u) => $u->id === $user->id) as $approver) {
                $approver->notify(new DisposalAwaitingApproval($disposal));
            }

            return $disposal;
        });

        if ($result instanceof JsonResponse) {
            return $result;
        }

        return (new DisposalResource($result->load(DisposalResource::WITH)))->response()->setStatusCode(201);
    }

    public function decide(Request $request, Disposal $disposal, string $decision): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->can('disposal.approve'), 403);
        $comment = trim((string) $request->input('comment'));
        if (mb_strlen($comment) < 5) {
            return Problem::invalid(['comment' => ['Un motif d’au moins 5 caractères est obligatoire.']]);
        }

        $result = DB::transaction(function () use ($disposal, $decision, $user, $comment) {
            $disposal = Disposal::query()->lockForUpdate()->findOrFail($disposal->id);

            return $decision === 'execute'
                ? $this->execute($disposal, $comment)
                : $this->review($disposal, $user, $decision === 'approve' ? DisposalApproval::APPROVE : DisposalApproval::REJECT, $comment);
        });

        if ($result instanceof JsonResponse) {
            return $result;
        }

        return (new DisposalResource($result->load(DisposalResource::WITH)))->response();
    }

    /** Bordereau d'élimination (PDF), disponible une fois la proposition validée. */
    public function bordereau(Request $request, Disposal $disposal): Response|JsonResponse
    {
        abort_unless((bool) $request->user()?->can('retention.view'), 403);
        if (! in_array($disposal->status, [Disposal::APPROVED, Disposal::EXECUTED], true)) {
            return Problem::response(409, 'Bordereau indisponible', 'Le bordereau n’est disponible qu’après les deux validations.');
        }
        $disposal->load(DisposalResource::WITH);
        $this->audit->record('export.run', $disposal, context: ['export' => 'bordereau d’élimination']);

        $dompdf = new Dompdf(['isRemoteEnabled' => false, 'defaultFont' => 'DejaVu Sans']);
        $dompdf->loadHtml(view('disposals.bordereau', ['disposal' => $disposal])->render());
        $dompdf->setPaper('A4');
        $dompdf->render();

        return response((string) $dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "inline; filename=\"bordereau-{$disposal->reference}.pdf\"",
        ]);
    }

    private function review(Disposal $disposal, User $user, string $decision, string $comment): Disposal|JsonResponse
    {
        if ($disposal->status !== Disposal::PENDING) {
            return Problem::response(409, 'Transition impossible', 'Cette proposition n’est plus en validation.');
        }
        if ($disposal->created_by === $user->id) {
            return Problem::response(403, 'Accès non autorisé', 'L’auteur de la proposition ne peut pas la valider.');
        }
        if ($disposal->approvals()->where('approver_id', $user->id)->exists()) {
            return Problem::response(409, 'Déjà validé', 'Vous avez déjà donné votre avis ; une autre personne doit valider.');
        }

        $disposal->approvals()->create(['approver_id' => $user->id, 'decision' => $decision, 'comment' => $comment, 'decided_at' => Carbon::now()]);
        $approvals = $disposal->approvals()->where('decision', DisposalApproval::APPROVE)->count();
        $status = match (true) {
            $decision === DisposalApproval::REJECT => Disposal::REJECTED,
            $approvals >= $disposal->required_approvals => Disposal::APPROVED,
            default => Disposal::PENDING,
        };
        $disposal->update(['status' => $status]);
        $this->audit->record($decision === DisposalApproval::REJECT ? 'disposal.reject' : 'disposal.approve', $disposal, context: ['motif' => $comment]);
        if ($status !== Disposal::PENDING) {
            $disposal->creator?->notify(new DisposalDecided($disposal));
        }

        return $disposal;
    }

    /** Destruction constatée : boîtes (et leurs dossiers) éliminées, documents éliminés et fichiers supprimés. */
    private function execute(Disposal $disposal, string $comment): Disposal|JsonResponse
    {
        if ($disposal->status !== Disposal::APPROVED) {
            return Problem::response(409, 'Transition impossible', 'La proposition doit être validée deux fois.');
        }
        $boxIds = $disposal->items()->where('object_type', 'box')->pluck('object_id');
        $documentIds = $disposal->items()->where('object_type', 'document')->pluck('object_id');

        Box::query()->whereIn('id', $boxIds)->update(['status' => Box::STATUS_DESTROYED, 'updated_at' => Carbon::now()]);
        Folder::query()->whereIn('box_id', $boxIds)->update(['status' => 'elimine', 'updated_at' => Carbon::now()]);
        $disk = app(DocumentFiles::class)->disk();
        Document::query()->whereIn('id', $documentIds)->with('versions')->get()->each(function (Document $document) use ($disk) {
            foreach ($document->versions as $version) {
                $disk->delete($version->path);
            }
            $document->forceFill(['status' => RetentionSchedule::STATUS_DOCUMENT_ELIMINATED])->save();
        });

        $disposal->update(['status' => Disposal::EXECUTED, 'executed_at' => Carbon::now()]);
        $this->audit->record('disposal.execute', $disposal, context: ['boites' => $boxIds->count(), 'documents' => $documentIds->count(), 'motif' => $comment]);

        return $disposal;
    }
}
