<?php

namespace App\Modules\Archives\Http\Resources;

use App\Modules\Archives\Models\Inventory;
use App\Modules\Archives\Models\InventoryFinding;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Campagne d'inventaire (PHY-007). Les constats ne sont joints que si la relation est chargée (fiche).
 * Attend les compteurs de Inventory::scopeWithTotals().
 *
 * @mixin Inventory
 */
class InventoryResource extends JsonResource
{
    public const WITH = ['creator', 'zone'];

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'zone' => $this->zone->code,
            'zone_label' => $this->zone_label,
            'status' => $this->status,
            'started_at' => $this->started_at->toIso8601ZuluString(),
            'closed_at' => $this->closed_at?->toIso8601ZuluString(),
            'expected' => (int) $this->expected_count,
            'found' => (int) $this->found_count,
            'discrepancies' => (int) $this->discrepancies_count,
            'created_by' => $this->creator->name ?? '—',
            'findings' => $this->whenLoaded('findings', fn () => $this->findings->map(fn (InventoryFinding $f) => self::finding($f))->values()),
        ];
    }

    /** @return array<string, mixed> */
    public static function finding(InventoryFinding $finding): array
    {
        return [
            'id' => $finding->id,
            'code' => $finding->code,
            'title' => $finding->title,
            'expected_location' => $finding->expected_label,
            'found_location' => $finding->found_label,
            'result' => $finding->result,
            'scanned_at' => $finding->scanned_at?->toIso8601ZuluString(),
            'scanned_by' => $finding->scanner?->name,
        ];
    }
}
