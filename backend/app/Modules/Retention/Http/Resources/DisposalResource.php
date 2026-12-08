<?php

namespace App\Modules\Retention\Http\Resources;

use App\Modules\Retention\Models\Disposal;
use App\Modules\Retention\Models\DisposalApproval;
use App\Modules\Retention\Models\DisposalItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Proposition d'élimination, avec ses éléments et les avis des valideurs.
 *
 * @mixin Disposal
 */
class DisposalResource extends JsonResource
{
    public const WITH = ['creator', 'items', 'approvals.approver'];

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'title' => $this->title,
            'status' => $this->status,
            'items_count' => $this->items->count(),
            'items' => $this->items->sortBy('reference')->map(fn (DisposalItem $i) => [
                'reference' => $i->reference,
                'title' => $i->title,
                'service' => $i->service,
                'due_at' => $i->due_at->toIso8601ZuluString(),
            ])->values()->all(),
            'created_by' => $this->creator->name ?? '—',
            'created_by_id' => $this->created_by,
            'created_at' => $this->created_at->toIso8601ZuluString(),
            'approvals' => $this->approvals->sortBy('decided_at')->map(fn (DisposalApproval $a) => [
                'approver' => $a->approver->name ?? '—',
                'decision' => $a->decision,
                'comment' => $a->comment,
                'decided_at' => $a->decided_at->toIso8601ZuluString(),
            ])->values()->all(),
            'required_approvals' => $this->required_approvals,
        ];
    }
}
