<?php

namespace App\Modules\Retention\Services;

use App\Modules\Archives\Models\Box;
use App\Modules\Documents\Models\Document;
use App\Modules\Identity\Models\User;
use App\Modules\Retention\Models\Disposal;
use App\Modules\Retention\Models\DisposalItem;
use App\Modules\Retention\Models\RetentionRule;
use Illuminate\Support\Carbon;

/**
 * Échéancier de conservation (RET-002) : pour chaque boîte et chaque document du périmètre soumis
 * à une règle, la date à laquelle son sort final est atteint (31 décembre de l'année d'échéance).
 * Un élément s'identifie par « box:{uuid} » ou « document:{uuid} ».
 */
class RetentionSchedule
{
    public const STATUS_DOCUMENT_ELIMINATED = 'elimine';

    /**
     * @return list<array{id: string, object_type: string, object_id: string, reference: string, title: string, service: string, rule: string, due_at: Carbon, final_disposition: string, legal_hold: bool, in_proposal: bool}>
     */
    public function itemsFor(User $user): array
    {
        $proposed = DisposalItem::query()
            ->whereHas('disposal', fn ($q) => $q->whereIn('status', Disposal::OPEN))
            ->get(['object_type', 'object_id'])
            ->map(fn (DisposalItem $i) => "{$i->object_type}:{$i->object_id}")
            ->flip();

        $items = [];
        $boxes = Box::query()->visibleTo($user)->where('status', '!=', Box::STATUS_DESTROYED)
            ->whereNotNull('retention_rule_id')->with(['retentionRule', 'service'])->get();
        foreach ($boxes as $box) {
            /** @var RetentionRule $rule */
            $rule = $box->retentionRule;
            $items[] = $this->item('box', $box->id, $box->reference, $box->title, $box->service->name, $rule, (int) $box->date_to->year, false, $proposed->has("box:{$box->id}"));
        }

        $documents = Document::query()->visibleTo($user)->where('status', '!=', self::STATUS_DOCUMENT_ELIMINATED)
            ->whereHas('type', fn ($q) => $q->whereNotNull('retention_rule_id'))->with(['type.retentionRule', 'service'])->get();
        foreach ($documents as $document) {
            /** @var RetentionRule $rule */
            $rule = $document->type->retentionRule;
            $items[] = $this->item('document', $document->id, $document->reference, $document->title, $document->service->name, $rule, (int) $document->document_date->year, $document->legal_hold, $proposed->has("document:{$document->id}"));
        }

        return $items;
    }

    /**
     * @return array{id: string, object_type: string, object_id: string, reference: string, title: string, service: string, rule: string, due_at: Carbon, final_disposition: string, legal_hold: bool, in_proposal: bool}
     */
    private function item(string $type, string $id, string $reference, string $title, string $service, RetentionRule $rule, int $closingYear, bool $legalHold, bool $inProposal): array
    {
        return [
            'id' => "{$type}:{$id}",
            'object_type' => $type,
            'object_id' => $id,
            'reference' => $reference,
            'title' => $title,
            'service' => $service,
            'rule' => sprintf('%s · %d ans', $rule->category, intdiv($rule->duration_months, 12)),
            'due_at' => Carbon::create($rule->dueYear($closingYear), 12, 31)->startOfDay(),
            'final_disposition' => $rule->final_disposition,
            'legal_hold' => $legalHold,
            'in_proposal' => $inProposal,
        ];
    }
}
