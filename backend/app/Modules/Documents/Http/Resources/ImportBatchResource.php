<?php

namespace App\Modules\Documents\Http\Resources;

use App\Modules\Documents\Models\ImportBatch;
use App\Modules\Documents\Models\ImportBatchItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Lot d'import (DIG-008) : paramètres communs et compteurs par résultat.
 * Les compteurs viennent de withTotals() ; à défaut, ils sont calculés.
 *
 * @mixin ImportBatch
 */
class ImportBatchResource extends JsonResource
{
    public const WITH = ['type', 'service', 'level'];

    /**
     * Compteurs par statut, à passer à withCount().
     *
     * @return array<int|string, mixed>
     */
    public static function counts(): array
    {
        $counts = ['items as total_count'];
        foreach (array_keys(ImportBatchItem::LABELS) as $status) {
            $counts["items as {$status}_count"] = fn (Builder $q) => $q->where('status', $status);
        }

        return $counts;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var ImportBatch $b */
        $b = $this->resource;
        $attributes = $b->getAttributes();
        if (! array_key_exists('total_count', $attributes)) {
            $b->loadCount(self::counts());
            $attributes = $b->getAttributes();
        }

        return [
            'id' => $b->id,
            'reference' => $b->reference,
            'label' => $b->label,
            'status' => $b->status,
            'type' => ['id' => $b->type->id, 'label' => $b->type->label],
            'service' => ['id' => $b->service->id, 'name' => $b->service->name],
            'confidentiality' => ['code' => $b->level->code, 'label' => $b->level->label],
            'document_date' => $b->document_date->toDateString(),
            'created_at' => $b->created_at->toIso8601String(),
            'closed_at' => $b->closed_at?->toIso8601String(),
            'counts' => [
                'total' => (int) $attributes['total_count'],
                ...collect(ImportBatchItem::LABELS)->map(fn (string $label, string $status) => (int) $attributes["{$status}_count"])->all(),
            ],
        ];
    }
}
