<?php

namespace App\Modules\Documents\Http\Resources;

use App\Modules\Archives\Services\LocationTree;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Models\DocumentRelation;
use App\Modules\Documents\Models\DocumentVersion;
use App\Modules\Documents\Services\DocumentHistory;
use App\Modules\Identity\Models\User;
use Illuminate\Http\Request;

/**
 * Fiche d'un document (DIG-004) : métadonnées, fichier courant, versions, relations (GED-004), dossier physique et historique.
 *
 * @mixin Document
 */
class DocumentResource extends DocumentSummaryResource
{
    public const WITH = [
        ...DocumentSummaryResource::WITH,
        'type.classificationNode', 'type.retentionRule', 'owner', 'editor', 'folder.box', 'versions.author',
        'outgoingRelations.target', 'incomingRelations.source',
    ];

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $current = $this->currentVersion;
        $folder = $this->folder;

        return [
            ...parent::toArray($request),
            'owner' => $this->owner->name ?? '—',
            'classification' => $this->type->classificationNode->label ?? $folder->box->classification ?? $this->type->retentionRule->category ?? '—',
            'keywords' => $this->keywords ?? [],
            'metadata' => collect($this->type->required_fields)
                ->mapWithKeys(fn (array $field) => [$field['label'] => (string) ($this->metadata[$field['key']] ?? '')])
                ->all(),
            'folder' => $folder !== null ? [
                'id' => $folder->id,
                'reference' => $folder->reference,
                'title' => $folder->title,
                'location_label' => app(LocationTree::class)->pathLabel($folder->box->location_id).' › '.$folder->box->reference,
            ] : null,
            'current_file' => $current !== null ? [
                'id' => $current->id,
                'mime' => $current->mime,
                'original_name' => $current->original_name,
                'size' => $current->size,
                'sha256' => $current->sha256,
                'av_status' => $current->av_status,
                'ocr_status' => $current->ocr_status,
                'ocr_engine' => $current->ocr_engine,
                'ocr_processed_at' => $current->ocr_processed_at?->toIso8601ZuluString(),
                'has_pdfa_derivative' => $current->derivative_path !== null,
                'integrity_checked_at' => $current->integrity_checked_at?->toIso8601ZuluString(),
                'integrity_ok' => $current->integrity_ok,
            ] : null,
            'versions' => $this->versions->sortByDesc('version_no')->map(fn (DocumentVersion $v) => [
                'id' => $v->id,
                'version_no' => $v->version_no,
                'file_id' => $v->id,
                'original_name' => $v->original_name,
                'size' => $v->size,
                'sha256' => $v->sha256,
                'comment' => $v->comment,
                'author' => $v->author->name ?? '—',
                'created_at' => $v->created_at->toIso8601ZuluString(),
                'is_current' => $v->is_current,
            ])->values()->all(),
            'relations' => $this->relatedDocuments($request),
            'legal_hold' => $this->legal_hold,
            // « partage » : consultation seule hors périmètre (GED-005)
            'access' => $request->attributes->get('document_access', 'perimetre'),
            'history' => app(DocumentHistory::class)->for($this->resource),
            'created_at' => $this->created_at->toIso8601ZuluString(),
            'created_by' => $this->owner->name ?? '—',
            'updated_by' => $this->editor->name ?? $this->owner->name ?? '—',
        ];
    }

    /**
     * Relations dans les deux sens, limitées aux documents que l'utilisateur peut voir (SRH-003 : une relation
     * vers un document hors périmètre ne révèle ni sa référence ni son titre).
     *
     * @return list<array{id: string, type: string, relation_type: string, direction: string, document_id: string, reference: string, title: string, status: string}>
     */
    private function relatedDocuments(Request $request): array
    {
        $links = [
            ...$this->outgoingRelations->map(fn (DocumentRelation $r) => [$r, 'from', $r->target]),
            ...$this->incomingRelations->map(fn (DocumentRelation $r) => [$r, 'to', $r->source]),
        ];
        $user = $request->user();
        $ids = array_map(fn (array $l) => $l[2]->id, $links);
        $visible = $user instanceof User && $ids !== []
            ? Document::query()->visibleTo($user)->whereIn('id', $ids)->pluck('id')->flip()
            : collect();

        $out = [];
        foreach ($links as [$relation, $direction, $other]) {
            if (! $visible->has($other->id)) {
                continue;
            }
            $out[] = [
                'id' => $relation->id,
                'type' => $relation->type,
                'relation_type' => DocumentRelation::label($relation->type, $direction),
                'direction' => $direction,
                'document_id' => $other->id,
                'reference' => $other->reference,
                'title' => $other->title,
                'status' => $other->status,
            ];
        }

        return $out;
    }
}
