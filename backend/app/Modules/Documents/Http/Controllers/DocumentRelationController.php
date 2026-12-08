<?php

namespace App\Modules\Documents\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Documents\Http\Resources\DocumentResource;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Models\DocumentRelation;
use App\Modules\Identity\Models\User;
use App\Support\Http\Problem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Relations entre documents (GED-004) : annexes, pièces justificatives, avenants, réponses…
 * Les deux documents doivent être dans le périmètre de l'utilisateur ; les fichiers ne sont pas dupliqués.
 * Ajout et retrait sont journalisés sur le document source.
 */
class DocumentRelationController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function store(Request $request, Document $document): JsonResponse
    {
        $user = $this->editable($request, $document);
        $request->merge(['target_reference' => mb_strtoupper(trim((string) $request->input('target_reference')))]);
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(DocumentRelation::TYPES))],
            'target_reference' => ['required', 'string', 'max:40'],
        ], [
            'type.*' => 'Choisissez le type de relation.',
            'target_reference.*' => 'Indiquez la référence du document lié.',
        ]);

        $target = Document::query()->visibleTo($user)->where('reference', $data['target_reference'])->first();
        if ($target === null) {
            return Problem::invalid(['target_reference' => ['Document introuvable ou hors de votre périmètre.']]);
        }
        if ($target->id === $document->id) {
            return Problem::invalid(['target_reference' => ['Un document ne peut pas être relié à lui-même.']]);
        }
        $exists = DocumentRelation::query()
            ->where(fn ($q) => $q->where(['source_id' => $document->id, 'target_id' => $target->id])
                ->orWhere(['source_id' => $target->id, 'target_id' => $document->id]))
            ->where('type', $data['type'])
            ->exists();
        if ($exists) {
            return Problem::invalid(['target_reference' => ['Cette relation existe déjà.']]);
        }

        DB::transaction(function () use ($document, $target, $data) {
            DocumentRelation::query()->create(['source_id' => $document->id, 'target_id' => $target->id, 'type' => $data['type']]);
            $this->audit->record('document.relate', $document, context: [
                'relation' => DocumentRelation::label($data['type'], 'from'),
                'document_lie' => $target->reference,
            ]);
        });

        return $this->detail($document)->setStatusCode(201);
    }

    public function destroy(Request $request, Document $document, DocumentRelation $relation): JsonResponse
    {
        $user = $this->editable($request, $document);
        $otherId = match ($document->id) {
            $relation->source_id => $relation->target_id,
            $relation->target_id => $relation->source_id,
            default => null,
        };
        $other = $otherId !== null ? Document::query()->visibleTo($user)->find($otherId) : null;
        abort_if($other === null, 404);

        DB::transaction(function () use ($document, $relation, $other) {
            $direction = $relation->source_id === $document->id ? 'from' : 'to';
            $relation->delete();
            $this->audit->record('document.unrelate', $document, context: [
                'relation' => DocumentRelation::label($relation->type, $direction),
                'document_lie' => $other->reference,
            ]);
        });

        return $this->detail($document);
    }

    /** Document visible et modifiable par l'utilisateur ; hors périmètre, il répond comme inexistant. */
    private function editable(Request $request, Document $document): User
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->can('document.view') && $document->isVisibleTo($user), 403);
        abort_unless($user->can('document.create'), 403);

        return $user;
    }

    private function detail(Document $document): JsonResponse
    {
        return (new DocumentResource($document->fresh(DocumentResource::WITH)))->response();
    }
}
