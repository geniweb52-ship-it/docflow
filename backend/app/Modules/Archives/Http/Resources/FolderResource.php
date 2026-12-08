<?php

namespace App\Modules\Archives\Http\Resources;

use App\Modules\Archives\Models\Folder;
use App\Modules\Archives\Models\Loan;
use App\Modules\Archives\Services\ArchiveHistory;
use App\Modules\Archives\Services\LocationTree;
use App\Modules\Documents\Http\Resources\DocumentSummaryResource;
use App\Modules\Documents\Models\Document;
use App\Modules\Retention\Models\RetentionRule;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Fiche d'un dossier (PHY-003), avec ses documents numériques (du périmètre) et ses prêts.
 *
 * @mixin Folder
 */
class FolderResource extends JsonResource
{
    public const WITH = ['level', 'box.service', 'box.retentionRule', 'box.owner', 'box.editor'];

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $box = $this->box;
        $rule = $box->retentionRule;
        $due = $rule?->dueYear((int) $box->date_to->year);

        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'title' => $this->title,
            'status' => $this->status,
            'box' => ['id' => $box->id, 'reference' => $box->reference, 'title' => $box->title],
            'location_label' => app(LocationTree::class)->pathLabel($box->location_id).' › '.$box->reference,
            'service' => $box->service->name,
            'owner' => $box->owner->name ?? '—',
            'classification' => $box->classification ?? '—',
            'dates_label' => $this->dates_label,
            'confidentiality' => ['code' => $this->level->code, 'label' => $this->level->label],
            'retention' => [
                'rule' => $rule !== null ? "{$rule->category} · {$rule->durationLabel()}" : 'Non définie',
                'due_label' => $rule === null || $rule->final_disposition === RetentionRule::DISPOSITION_CONSERVATION ? '—' : "31/12/{$due}",
                'final_disposition' => match ($rule?->final_disposition) {
                    RetentionRule::DISPOSITION_ELIMINATION => 'Élimination',
                    RetentionRule::DISPOSITION_REVIEW => 'Tri (examen)',
                    RetentionRule::DISPOSITION_CONSERVATION => 'Conservation définitive',
                    default => '—',
                },
            ],
            'documents' => DocumentSummaryResource::collection(
                $request->user() !== null
                    ? Document::query()->where('folder_id', $this->id)->visibleTo($request->user())->with(DocumentSummaryResource::WITH)->orderBy('reference')->get()
                    : [],
            )->resolve($request),
            'loans' => LoanResource::collection(
                Loan::query()->where('folder_id', $this->id)->with(LoanResource::WITH)->orderByDesc('requested_at')->get(),
            )->resolve($request),
            'history' => app(ArchiveHistory::class)->forFolder($this->resource),
            'created_at' => $this->created_at->toIso8601ZuluString(),
            'updated_at' => $this->updated_at->toIso8601ZuluString(),
            'updated_by' => $box->editor->name ?? $box->owner->name ?? '—',
        ];
    }
}
