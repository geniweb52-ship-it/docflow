<?php

namespace App\Modules\Archives\Http\Resources;

use App\Modules\Archives\Models\Movement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Ligne du registre des déplacements. Attend box et actor chargés.
 *
 * @mixin Movement
 */
class MovementResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'object_reference' => $this->box->reference,
            'object_label' => $this->box->title,
            'from_label' => $this->from_label,
            'to_label' => $this->to_label,
            'type' => $this->movement_type,
            'type_label' => Movement::TYPES[$this->movement_type] ?? $this->movement_type,
            'reason' => $this->reason,
            'actor' => $this->actor->name ?? '—',
            'moved_at' => $this->moved_at->toIso8601ZuluString(),
        ];
    }
}
