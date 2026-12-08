<?php

namespace App\Modules\Documents\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Models\DocumentShare;
use App\Modules\Documents\Notifications\DocumentShared;
use App\Modules\Identity\Models\User;
use App\Modules\Retention\Services\RetentionSchedule;
use App\Support\Http\Problem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Partage interne d'un document (GED-005). Seul un utilisateur qui voit le document dans son périmètre et peut
 * déposer des documents le partage. Le destinataire reçoit une consultation seule (aperçu, pas de téléchargement),
 * limitée dans le temps et jamais au-dessus de son niveau de confidentialité maximal.
 */
class DocumentShareController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request, Document $document): JsonResponse
    {
        $this->manager($request, $document);
        $shares = $document->shares()->with(['recipient.service', 'sharer'])->latest()->get();

        return response()->json(['data' => $shares->map(fn (DocumentShare $s) => $s->toApi())->all()]);
    }

    /** Collègues à qui le document peut être partagé : comptes actifs dont le niveau maximal couvre le document. */
    public function candidates(Request $request, Document $document): JsonResponse
    {
        $user = $this->manager($request, $document);
        $q = trim((string) $request->query('q', ''));
        $rank = (int) $document->level->rank;

        $users = User::query()->with('service')
            ->where('status', User::STATUS_ACTIVE)
            ->whereKeyNot($user->id)
            ->when($q !== '', fn (Builder $b) => $b->where(fn (Builder $w) => $w
                ->where('name', 'ilike', '%'.addcslashes($q, '%_\\').'%')
                ->orWhere('username', 'ilike', '%'.addcslashes($q, '%_\\').'%')))
            ->whereExists(fn ($s) => $s->select(DB::raw(1))->from('user_scopes')
                ->join('confidentiality_levels', 'confidentiality_levels.id', '=', 'user_scopes.confidentiality_level_id')
                ->whereColumn('user_scopes.user_id', 'users.id')
                ->where('confidentiality_levels.rank', '>=', $rank))
            ->orderBy('name')->limit(10)->get();

        return response()->json(['data' => $users->map(fn (User $u) => [
            'id' => $u->id,
            'name' => $u->name,
            'username' => $u->username,
            'service' => $u->service->name ?? '—',
            'in_scope' => $document->isVisibleTo($u),
        ])->all()]);
    }

    public function store(Request $request, Document $document): JsonResponse
    {
        $user = $this->manager($request, $document);
        $data = $request->validate([
            'recipient_id' => ['required', 'uuid', 'exists:users,id'],
            'days' => ['nullable', 'integer', 'min:1', 'max:'.DocumentShare::MAX_DAYS],
            'message' => ['nullable', 'string', 'max:500'],
        ], [
            'recipient_id.*' => 'Choisissez un collègue.',
            'days.*' => 'Durée de 1 à '.DocumentShare::MAX_DAYS.' jours.',
            'message.*' => 'Message de 500 caractères au plus.',
        ]);

        if (in_array($document->status, [Document::STATUS_QUARANTINE, Document::STATUS_BLOCKED, RetentionSchedule::STATUS_DOCUMENT_ELIMINATED], true)) {
            return Problem::response(409, 'Partage impossible', 'Seul un document sain et disponible peut être partagé.');
        }
        /** @var User $recipient */
        $recipient = User::query()->findOrFail($data['recipient_id']);
        if ($recipient->id === $user->id || $recipient->status !== User::STATUS_ACTIVE) {
            return Problem::invalid(['recipient_id' => ['Choisissez un autre collègue, dont le compte est actif.']]);
        }
        if (Document::maxRankOf($recipient) < (int) $document->level->rank) {
            return Problem::invalid(['recipient_id' => ["{$recipient->name} n’est pas habilité(e) au niveau « {$document->level->label} »."]]);
        }
        $existing = $document->shares()->active()->where('recipient_id', $recipient->id)->first();
        if ($existing !== null) {
            return Problem::response(409, 'Déjà partagé', "Ce document est déjà partagé avec {$recipient->name} jusqu’au {$existing->expires_at->format('d/m/Y')}.");
        }

        $share = DB::transaction(function () use ($document, $recipient, $user, $data) {
            $share = DocumentShare::query()->create([
                'document_id' => $document->id,
                'recipient_id' => $recipient->id,
                'shared_by' => $user->id,
                'message' => isset($data['message']) && trim($data['message']) !== '' ? trim($data['message']) : null,
                'expires_at' => Carbon::now()->addDays((int) ($data['days'] ?? DocumentShare::DEFAULT_DAYS))->endOfDay(),
            ]);
            $this->audit->record('document.share', $document, context: [
                'destinataire' => $recipient->name,
                'jusqu_au' => $share->expires_at->format('d/m/Y'),
            ]);

            return $share;
        });
        $recipient->notify(new DocumentShared($share->load(['document', 'sharer'])));

        return response()->json(['data' => $share->load(['recipient.service', 'sharer'])->toApi()], 201);
    }

    public function revoke(Request $request, DocumentShare $share): JsonResponse|Response
    {
        /** @var User $user */
        $user = $request->user();
        $document = $share->document;
        $mayRevoke = $share->shared_by === $user->id || ($user->can('document.create') && $document->isVisibleTo($user));
        abort_unless($mayRevoke, 403);
        if ($share->revoked_at !== null) {
            return response()->noContent();
        }

        DB::transaction(function () use ($share, $document, $user) {
            $share->update(['revoked_at' => Carbon::now(), 'revoked_by' => $user->id]);
            $this->audit->record('document.share_revoke', $document, context: ['destinataire' => $share->recipient->name]);
        });

        return response()->noContent();
    }

    /** « Partagés avec moi » : partages en vigueur reçus par l'utilisateur. */
    public function received(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->can('document.view'), 403);
        $shares = DocumentShare::query()->active()->where('recipient_id', $user->id)
            ->whereHas('document', fn (Builder $q) => $q->sharedWith($user))
            ->with(['document.type', 'document.service', 'document.level', 'sharer'])
            ->orderByDesc('created_at')->get();

        return response()->json(['data' => $shares->map(fn (DocumentShare $s) => [
            'id' => $s->id,
            'document' => [
                'id' => $s->document->id,
                'reference' => $s->document->reference,
                'title' => $s->document->title,
                'type' => $s->document->type->label,
                'service' => $s->document->service->name,
                'confidentiality' => $s->document->level->code,
            ],
            'shared_by' => $s->sharer->name ?? '—',
            'message' => $s->message,
            'created_at' => $s->created_at->toIso8601ZuluString(),
            'expires_at' => $s->expires_at->toIso8601ZuluString(),
        ])->all()]);
    }

    private function manager(Request $request, Document $document): User
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->can('document.view') && $user->can('document.create') && $document->isVisibleTo($user), 403);

        return $user;
    }
}
