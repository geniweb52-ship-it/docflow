<?php

namespace App\Modules\Documents\Http\Resources;

use App\Modules\Documents\Models\Document;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Ligne de la liste des documents.
 *
 * @mixin Document
 */
class DocumentSummaryResource extends JsonResource
{
    public const WITH = ['type', 'service', 'level', 'currentVersion'];

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'title' => $this->title,
            'type' => $this->type->label,
            'service' => $this->service->name,
            'confidentiality' => $this->level->code,
            'status' => $this->status,
            'version' => $this->currentVersion->version_no ?? 1,
            'date' => (string) $this->document_date->year,
            'size' => $this->currentVersion->size ?? 0,
            'updated_at' => $this->updated_at->toIso8601ZuluString(),
        ];
    }
}
