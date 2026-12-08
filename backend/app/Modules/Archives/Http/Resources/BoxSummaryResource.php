<?php

namespace App\Modules\Archives\Http\Resources;

use App\Modules\Archives\Models\Box;
use App\Modules\Archives\Models\BoxIncident;
use App\Modules\Archives\Services\LocationTree;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Ligne de la liste des boîtes. Attend service et level chargés.
 *
 * @mixin Box
 */
class BoxSummaryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'qr_code' => $this->reference,
            'title' => $this->title,
            'service' => $this->service->name,
            'date_from' => $this->date_from->toDateString(),
            'date_to' => $this->date_to->toDateString(),
            'location_label' => app(LocationTree::class)->pathLabel($this->location_id),
            'confidentiality' => $this->level->code,
            'status' => $this->status,
            'folders_count' => array_key_exists('folders_count', $this->resource->getAttributes())
                ? (int) $this->resource->getAttribute('folders_count')
                : $this->folders->count(),
            'open_incidents' => array_key_exists('open_incidents_count', $this->resource->getAttributes())
                ? (int) $this->resource->getAttribute('open_incidents_count')
                : $this->incidents->where('status', BoxIncident::OPEN)->count(),
            'updated_at' => $this->updated_at->toIso8601ZuluString(),
        ];
    }
}
