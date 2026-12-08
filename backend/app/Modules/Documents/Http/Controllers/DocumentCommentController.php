<?php

namespace App\Modules\Documents\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Models\DocumentComment;
use App\Modules\Documents\Notifications\DocumentCommented;
use App\Modules\Identity\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Commentaires sur un document (§4.5). Toute personne qui peut lire le document (périmètre ou partage) lit
 * et écrit des commentaires ; le propriétaire du document est prévenu. Un commentaire ne se modifie pas ;
 * son auteur peut le retirer.
 */
class DocumentCommentController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request, Document $document): JsonResponse
    {
        $user = $this->reader($request, $document);
        $comments = $document->comments()->with('author')->orderBy('created_at')->get();

        return response()->json(['data' => $comments->map(fn (DocumentComment $c) => $c->toApi($user))->all()]);
    }

    public function store(Request $request, Document $document): JsonResponse
    {
        $user = $this->reader($request, $document);
        $data = $request->validate(
            ['body' => ['required', 'string', 'min:2', 'max:2000']],
            ['body.*' => 'Écrivez un commentaire (2 à 2 000 caractères).'],
        );

        $comment = DB::transaction(function () use ($document, $user, $data) {
            $comment = DocumentComment::query()->create([
                'document_id' => $document->id,
                'author_id' => $user->id,
                'body' => trim($data['body']),
            ]);
            // Le texte n'est pas copié dans le journal : il peut contenir des informations du document
            $this->audit->record('document.comment', $document, context: ['commentaire' => $comment->id]);

            return $comment;
        });

        $owner = $document->owner;
        if ($owner !== null && $owner->id !== $user->id && $owner->status === User::STATUS_ACTIVE) {
            $owner->notify(new DocumentCommented($document, $user));
        }

        return response()->json(['data' => $comment->load('author')->toApi($user)], 201);
    }

    public function destroy(Request $request, DocumentComment $comment): JsonResponse
    {
        $user = $this->reader($request, $comment->document);
        abort_unless($comment->author_id === $user->id, 403);
        if ($comment->deleted_at === null) {
            DB::transaction(function () use ($comment) {
                $comment->update(['deleted_at' => Carbon::now(), 'body' => '']);
                $this->audit->record('document.comment_delete', $comment->document, context: ['commentaire' => $comment->id]);
            });
        }

        return response()->json(['data' => $comment->load('author')->toApi($user)]);
    }

    private function reader(Request $request, Document $document): User
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->can('document.view') && ($document->isVisibleTo($user) || $document->isSharedWith($user)), 403);

        return $user;
    }
}
