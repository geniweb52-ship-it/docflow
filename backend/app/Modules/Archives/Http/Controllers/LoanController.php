<?php

namespace App\Modules\Archives\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Archives\Http\Requests\StoreLoanRequest;
use App\Modules\Archives\Http\Resources\LoanResource;
use App\Modules\Archives\Models\Box;
use App\Modules\Archives\Models\Folder;
use App\Modules\Archives\Models\Loan;
use App\Modules\Archives\Notifications\LoanOverdue;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Identity\Models\User;
use App\Support\Http\ListQuery;
use App\Support\Http\Problem;
use App\Support\Http\TabularExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Prêts (PHY-006). Un demandeur ne voit que ses prêts ; un valideur (loan.approve) voit ceux
 * des boîtes de son périmètre et fait avancer le cycle : approuver, refuser, remettre, retour.
 */
class LoanController extends Controller
{
    public const TABS = ['demandes', 'en_cours', 'retard', 'historique', 'miennes'];

    /** Condition de retour : « Bon », ou « Incomplet » / « Abîmé » suivi d'une observation. */
    private const CONDITIONS = ['Bon', 'Incomplet', 'Abîmé'];

    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): JsonResponse
    {
        abort_unless((bool) $request->user()?->can('loan.request'), 403);
        $request->validate(['tab' => ['nullable', 'in:'.implode(',', LoanController::TABS)]]);
        /** @var User $user */
        $user = $request->user();
        $canApprove = $user->can('loan.approve');
        $tab = (string) $request->query('tab', $canApprove ? 'demandes' : 'miennes');

        $counts = [];
        foreach (self::TABS as $key) {
            $counts[$key] = $this->tabQuery($user, $canApprove, $key)->count();
        }

        return response()->json([
            ...ListQuery::paginate(
                $request,
                $this->tabQuery($user, $canApprove, $tab)->with(LoanResource::WITH),
                LoanResource::class,
                sorts: [
                    'requested_at' => 'requested_at',
                    'due_at' => 'due_at',
                    'reference' => 'reference',
                    'requester' => fn (Builder $q, string $dir) => $q->orderBy(User::query()->select('name')->whereColumn('users.id', 'loans.requester_id'), $dir),
                ],
                searchable: ['reference', 'reason'],
                defaultSort: '-requested_at',
            ),
            'counts' => $counts,
        ]);
    }

    /**
     * Prêts d'un onglet : ceux du périmètre pour un valideur, sinon (et pour « miennes ») ceux du demandeur.
     *
     * @return Builder<Loan>
     */
    private function tabQuery(User $user, bool $canApprove, string $tab): Builder
    {
        $query = $canApprove && $tab !== 'miennes'
            ? Loan::query()->whereHas('box', fn (Builder $q) => $q->visibleTo($user))
            : Loan::query()->where('requester_id', $user->id);

        return match ($tab) {
            'demandes' => $query->whereIn('status', [Loan::REQUESTED, Loan::APPROVED]),
            'en_cours' => $query->where('status', Loan::OUT),
            'retard' => $query->overdue(),
            'historique' => $query->whereIn('status', [Loan::RETURNED, Loan::REJECTED]),
            default => $query,
        };
    }

    public function store(StoreLoanRequest $request): JsonResponse
    {
        $data = $request->validated();
        /** @var User $user */
        $user = $request->user();

        $folder = isset($data['folder_id']) ? Folder::query()->find($data['folder_id']) : null;
        $box = $folder->box ?? (isset($data['box_id']) ? Box::query()->find($data['box_id']) : null);
        abort_if($box === null || ! $box->isVisibleTo($user) || (isset($data['folder_id']) && $folder === null), 403);

        $loan = DB::transaction(function () use ($data, $user, $box, $folder) {
            Box::query()->whereKey($box->id)->lockForUpdate()->first();
            $active = Loan::query()->whereIn('status', Loan::ACTIVE)
                ->when($folder, fn (Builder $q) => $q->where(fn (Builder $w) => $w->where('folder_id', $folder?->id)->orWhere(fn (Builder $b) => $b->where('box_id', $folder?->box_id)->whereNull('folder_id'))))
                ->when($folder === null, fn (Builder $q) => $q->where('box_id', $box->id))
                ->exists();
            if ($active) {
                return null;
            }

            $now = Carbon::now();
            $loan = Loan::query()->create([
                'reference' => Loan::referenceFor($now->year, 300 + (int) DB::scalar("select nextval('loan_number_seq')")),
                'box_id' => $box->id,
                'folder_id' => $folder?->id,
                'requester_id' => $user->id,
                'reason' => $data['reason'],
                'status' => Loan::REQUESTED,
                'requested_at' => $now,
                'due_at' => Carbon::parse($data['due_at'])->endOfDay(),
            ]);
            $this->audit->record('loan.request', $loan, context: ['objet' => ($folder ?? $box)->reference]);

            return $loan;
        });

        if ($loan === null) {
            return Problem::invalid(['reason' => ['Une demande est déjà en cours pour cet objet.']], 'Une demande est déjà en cours pour cet objet.');
        }

        return response()->json(['data' => ['id' => $loan->id, 'reference' => $loan->reference]], 201);
    }

    public function transition(Request $request, Loan $loan, string $action): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->can('loan.approve') && $loan->box->isVisibleTo($user), 403);
        $request->validate(['comment' => ['nullable', 'string', 'max:500'], 'condition' => ['nullable', 'string', 'max:250']]);

        $result = DB::transaction(function () use ($request, $loan, $action, $user) {
            $loan = Loan::query()->lockForUpdate()->findOrFail($loan->id);
            $object = $loan->folder ?? $loan->box;

            return match ($action) {
                'approve' => $this->approve($loan, $user, trim((string) $request->input('comment'))),
                'reject' => $this->reject($loan, $user, trim((string) $request->input('comment'))),
                'checkout' => $this->checkout($loan, $object),
                default => $this->giveBack($loan, $object, trim((string) $request->input('condition'))),
            };
        });

        if ($result instanceof JsonResponse) {
            return $result;
        }

        return (new LoanResource($result->load(LoanResource::WITH)))->response();
    }

    /** Relance in-app des emprunteurs en retard (périmètre du valideur). */
    /**
     * Rapport des prêts d'un onglet (CDC §4.13 : retards, consultations des archives physiques), CSV ou XLSX.
     * Réservé aux valideurs : prêts des boîtes de leur périmètre. Journalisé.
     */
    public function export(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->can('loan.approve') && $user->can('export.run'), 403);
        $request->validate(['tab' => ['nullable', 'in:'.implode(',', array_diff(self::TABS, ['miennes']))]]);
        $tab = (string) $request->query('tab', 'retard');

        $loans = $this->tabQuery($user, true, $tab)->with(['box.service', 'folder', 'requester', 'approver'])->orderBy('requested_at')->get();
        $this->audit->record('export.run', 'report', context: ['export' => "prêts ({$tab})", 'lignes' => $loans->count(), 'format' => $request->query('format') === 'xlsx' ? 'xlsx' : 'csv'], objectReference: 'prêts');

        return TabularExport::download($request, "prets-{$tab}", ['Référence', 'Objet', 'Intitulé', 'Service', 'Demandeur', 'Motif', 'Statut', 'Demandé le', 'Sorti le', 'Retour prévu', 'Retourné le', 'Jours de retard', 'État au retour', 'Validé par'],
            $loans->map(fn (Loan $l) => [
                $l->reference, ($l->folder ?? $l->box)->reference, $l->folder->title ?? $l->box->title, $l->box->service->name,
                $l->requester->name, $l->reason, Loan::STATUS_LABELS[$l->displayStatus()] ?? $l->status,
                TabularExport::dateTime($l->requested_at), TabularExport::dateTime($l->out_at), TabularExport::date($l->due_at),
                TabularExport::dateTime($l->returned_at), $l->daysLate(), $l->return_condition, $l->approver->name ?? null,
            ]), 'Prêts');
    }

    public function remindOverdue(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->can('loan.approve'), 403);

        $overdue = Loan::query()->overdue()->whereHas('box', fn (Builder $q) => $q->visibleTo($user))->with(['box', 'folder', 'requester'])->get();
        foreach ($overdue as $loan) {
            $loan->requester->notify(new LoanOverdue($loan));
        }
        $this->audit->record('loan.remind', 'loan', context: ['prets' => $overdue->count()], objectReference: "{$overdue->count()} prêts");

        return response()->json(['data' => ['sent' => $overdue->count()]]);
    }

    private function approve(Loan $loan, User $user, string $comment): Loan|JsonResponse
    {
        if ($loan->status !== Loan::REQUESTED) {
            return Problem::response(409, 'Transition impossible', 'Seule une demande peut être approuvée.');
        }
        if ($loan->requester_id === $user->id) {
            return Problem::response(403, 'Accès non autorisé', 'Vous ne pouvez pas approuver votre propre demande.');
        }
        $loan->update(['status' => Loan::APPROVED, 'approver_id' => $user->id, 'decision_comment' => $comment !== '' ? $comment : null]);
        $this->audit->record('loan.approve', $loan);

        return $loan;
    }

    private function reject(Loan $loan, User $user, string $comment): Loan|JsonResponse
    {
        if (! in_array($loan->status, [Loan::REQUESTED, Loan::APPROVED], true)) {
            return Problem::response(409, 'Transition impossible', 'Cette demande ne peut plus être refusée.');
        }
        if (mb_strlen($comment) < 5) {
            return Problem::invalid(['comment' => ['Indiquez le motif du refus.']]);
        }
        $loan->update(['status' => Loan::REJECTED, 'approver_id' => $user->id, 'decision_comment' => $comment]);
        $this->audit->record('loan.reject', $loan, context: ['motif' => $comment]);

        return $loan;
    }

    private function checkout(Loan $loan, Box|Folder $object): Loan|JsonResponse
    {
        if ($loan->status !== Loan::APPROVED) {
            return Problem::response(409, 'Transition impossible', 'Le prêt doit être approuvé avant la remise.');
        }
        $loan->update(['status' => Loan::OUT, 'out_at' => Carbon::now()]);
        // Boîte ou dossier : même statut « prêté »
        $object->forceFill(['status' => 'prete'])->save();
        $this->audit->record('loan.checkout', $loan, context: [
            'objet' => $object->reference,
            'emprunteur' => "{$loan->requester->name} ({$loan->requester->service->name})",
            'retour_prevu' => $loan->due_at->format('d/m'),
        ]);

        return $loan;
    }

    private function giveBack(Loan $loan, Box|Folder $object, string $condition): Loan|JsonResponse
    {
        if ($loan->status !== Loan::OUT) {
            return Problem::response(409, 'Transition impossible', 'Ce prêt n’est pas sorti.');
        }
        $state = trim(explode(' — ', $condition, 2)[0]);
        $note = trim(explode(' — ', $condition, 2)[1] ?? '');
        if (! in_array($state, self::CONDITIONS, true)) {
            return Problem::invalid(['condition' => ['Indiquez l’état au retour.']]);
        }
        if ($state !== 'Bon' && mb_strlen($note) < 5) {
            return Problem::invalid(['condition' => ['Décrivez le problème constaté (5 caractères minimum).']]);
        }
        $loan->update(['status' => Loan::RETURNED, 'returned_at' => Carbon::now(), 'return_condition' => $condition]);
        $object->forceFill(['status' => $object instanceof Folder ? 'en_place' : Box::STATUS_AVAILABLE])->save();
        $this->audit->record('loan.return', $loan, context: [
            'objet' => $object->reference,
            'emprunteur' => $loan->requester->name,
            'etat' => $condition,
        ]);

        return $loan;
    }
}
