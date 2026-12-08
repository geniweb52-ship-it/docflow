<?php

namespace App\Modules\Archives\Http\Resources;

use App\Modules\Archives\Models\Box;
use App\Modules\Archives\Models\BoxIncident;
use App\Modules\Archives\Models\Folder;
use App\Modules\Archives\Services\ArchiveHistory;
use App\Modules\Archives\Services\LocationTree;
use App\Modules\Retention\Models\RetentionRule;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Fiche d’une boîte (PHY-002).
 *
 * @mixin Box
 */
class BoxResource extends JsonResource
{
    /** Relations nécessaires à la fiche. */
    public const WITH = ['service', 'level', 'retentionRule', 'owner', 'editor', 'folders', 'incidents.folder', 'incidents.reporter', 'incidents.resolver'];

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $tree = app(LocationTree::class);
        $path = array_map(fn ($l) => [
            'type' => $l->type,
            'code' => $l->code,
            'label' => $l->isShelf() ? "{$l->label} · position {$this->position}" : $l->label,
        ], $tree->ancestry($this->location_id));
        $folders = $this->folders->sortBy('reference')->values();

        return [
            ...(new BoxSummaryResource($this->resource))->toArray($request),
            'service' => ['id' => $this->service->id, 'name' => $this->service->name],
            'owner' => $this->owner->name ?? '—',
            'typology' => $this->typology,
            // Métrage saisi (PHY-002), sinon estimation à 1,7 cm par dossier
            'linear_meters' => $this->linear_meters !== null ? (float) $this->linear_meters : null,
            'volume_ml' => $this->linear_meters !== null ? (float) $this->linear_meters : round($folders->count() * 1.7) / 100,
            'volume_estimated' => $this->linear_meters === null,
            'date_from' => $this->date_from->toDateString(),
            'date_to' => $this->date_to->toDateString(),
            'allowed_statuses' => $this->allowedStatuses($request),
            'folders_count' => $folders->count(),
            'condition' => $this->condition,
            'confidentiality' => ['code' => $this->level->code, 'label' => $this->level->label],
            'retention' => $this->retention($this->retentionRule),
            'location_path' => $path,
            'folders' => $folders->map(fn (Folder $f) => [
                'id' => $f->id,
                'reference' => $f->reference,
                'title' => $f->title,
                'dates_label' => $f->dates_label,
                'digitized_pages' => $f->digitized_pages,
                'status' => $f->status,
            ])->all(),
            // Fiches d'incident matériel (PHY-009) : ouvertes d'abord, puis les plus récentes
            'incidents' => $this->incidents->sortByDesc(fn (BoxIncident $i) => [$i->status === BoxIncident::OPEN, $i->reported_at->getTimestamp()])
                ->values()->map(fn (BoxIncident $i) => $i->toApi())->all(),
            'history' => app(ArchiveHistory::class)->forBox($this->resource),
            'created_at' => $this->created_at->toIso8601ZuluString(),
            'updated_by' => $this->editor->name ?? $this->owner->name ?? '—',
        ];
    }

    /**
     * États que l'utilisateur peut donner à la boîte à la main (PHY-008), avec leur libellé.
     *
     * @return list<array{value: string, label: string}>
     */
    private function allowedStatuses(Request $request): array
    {
        $user = $request->user();
        if ($user === null || ! $user->can('box.update')) {
            return [];
        }
        $targets = Box::MANUAL_TRANSITIONS[$this->status] ?? [];
        if (! $user->can('loan.approve')) {
            // Bloquer ou débloquer une boîte est réservé aux valideurs
            $targets = $this->status === 'bloquee' ? [] : array_values(array_diff($targets, ['bloquee']));
        }

        return array_map(fn (string $s) => ['value' => $s, 'label' => Box::STATUS_LABELS[$s]], $targets);
    }

    /** @return array{rule: string, final_disposition: string} */
    private function retention(?RetentionRule $rule): array
    {
        if ($rule === null) {
            return ['rule' => 'Non définie', 'final_disposition' => '—'];
        }
        $due = $rule->dueYear((int) $this->date_to->year);

        return [
            'rule' => $rule->durationLabel(),
            'final_disposition' => match ($rule->final_disposition) {
                RetentionRule::DISPOSITION_CONSERVATION => 'Conservation définitive',
                RetentionRule::DISPOSITION_REVIEW => "Examen en {$due}",
                default => "Élimination en {$due}",
            },
        ];
    }
}
