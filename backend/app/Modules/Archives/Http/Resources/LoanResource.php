<?php

namespace App\Modules\Archives\Http\Resources;

use App\Modules\Archives\Models\Loan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Prêt (PHY-006). Attend box, folder, requester.service et approver chargés.
 *
 * @mixin Loan
 */
class LoanResource extends JsonResource
{
    public const WITH = ['box', 'folder', 'requester.service', 'approver'];

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $object = $this->folder ?? $this->box;

        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'object_type' => $this->folder_id !== null ? 'folder' : 'box',
            'object_id' => $object->id,
            'object_reference' => $object->reference,
            'object_title' => $object->title,
            'requester' => $this->requester->name,
            'requester_service' => $this->requester->service->name ?? '—',
            'requester_id' => $this->requester_id,
            'approver' => $this->approver?->name,
            'reason' => $this->reason,
            'status' => $this->displayStatus(),
            'requested_at' => $this->requested_at->toIso8601ZuluString(),
            'out_at' => $this->out_at?->toIso8601ZuluString(),
            'due_at' => $this->due_at->toIso8601ZuluString(),
            'returned_at' => $this->returned_at?->toIso8601ZuluString(),
            'return_condition' => $this->return_condition,
            'decision_comment' => $this->decision_comment,
        ];
    }
}
