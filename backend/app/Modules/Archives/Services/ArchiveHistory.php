<?php

namespace App\Modules\Archives\Services;

use App\Modules\Archives\Models\Box;
use App\Modules\Archives\Models\Folder;
use App\Modules\Archives\Models\Loan;
use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Audit\Services\AuditActions;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Carbon;

/**
 * Historique d'une boîte ou d'un dossier, lu dans le journal d'audit (source unique, inaltérable).
 * Les archives reprises sans évènement de création reçoivent une ligne « Création » déduite de leur date.
 */
class ArchiveHistory
{
    private const LIMIT = 50;

    /** action journalisée => [type d'entrée, titre] */
    private const KINDS = [
        'box.create' => ['create', 'Création'],
        'box.update' => ['update', 'Modification'],
        'box.incident' => ['update', 'Incident matériel signalé'],
        'box.incident_resolved' => ['update', 'Incident matériel traité'],
        'folder.create' => ['update', 'Dossier ajouté'],
        'folder.update' => ['update', 'Modification'],
        'label.print' => ['label', 'Étiquette imprimée'],
        'movement.create' => ['movement', 'Déplacement'],
        'loan.checkout' => ['loan_out', 'Prêt sorti'],
        'loan.return' => ['loan_return', 'Retour de prêt'],
        'inventory.finding' => ['inventory', 'Inventoriée'],
    ];

    /** Évènements de prêt repris dans l'historique de l'objet prêté. */
    private const LOAN_ACTIONS = ['loan.checkout', 'loan.return'];

    /**
     * @return list<array{id: string, kind: string, title: string, detail: string, actor: string, occurred_at: string}>
     */
    public function forBox(Box $box): array
    {
        $folderIds = $box->folders()->pluck('id')->all();
        $loanIds = Loan::query()->where('box_id', $box->id)->pluck('id')->all();
        $events = AuditEvent::query()
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('object_type', 'box')->where('object_id', $box->id))
                ->orWhere(fn ($w) => $w->where('object_type', 'folder')->where('action', 'folder.create')->whereIn('object_id', $folderIds))
                ->orWhere(fn ($w) => $w->where('object_type', 'loan')->whereIn('action', self::LOAN_ACTIONS)->whereIn('object_id', $loanIds)))
            ->orderByDesc('seq')->limit(self::LIMIT)->get();

        return $this->entries($events->all(), $box->created_at, $box->owner?->name, 'box.create', "Versement du service {$box->service->name}");
    }

    /**
     * @return list<array{id: string, kind: string, title: string, detail: string, actor: string, occurred_at: string}>
     */
    public function forFolder(Folder $folder): array
    {
        $loanIds = Loan::query()->where('folder_id', $folder->id)->pluck('id')->all();
        $events = AuditEvent::query()
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('object_type', 'folder')->where('object_id', $folder->id))
                ->orWhere(fn ($w) => $w->where('object_type', 'loan')->whereIn('action', self::LOAN_ACTIONS)->whereIn('object_id', $loanIds)))
            ->orderByDesc('seq')->limit(self::LIMIT)->get();

        return $this->entries($events->all(), $folder->created_at, $folder->box->owner?->name, 'folder.create', "Classé dans {$folder->box->reference}");
    }

    /**
     * @param  list<AuditEvent>  $events
     * @return list<array{id: string, kind: string, title: string, detail: string, actor: string, occurred_at: string}>
     */
    private function entries(array $events, Carbon $createdAt, ?string $owner, string $creationAction, string $creationDetail): array
    {
        $names = User::query()->whereIn('id', array_filter(array_map(fn (AuditEvent $e) => $e->actor_id, $events)))->pluck('name', 'id');

        $out = array_map(function (AuditEvent $e) use ($names) {
            [$kind, $title] = self::KINDS[$e->action] ?? ['update', AuditActions::label($e->action)];
            $context = $e->context;
            $detail = match ($e->action) {
                'folder.create' => trim(($e->object_reference ?? '').' · '.($context['intitule'] ?? ''), ' ·'),
                'movement.create' => ($context['de'] ?? '?').' → '.($context['vers'] ?? '?').' · motif : '.mb_strtolower($context['motif'] ?? ''),
                'loan.checkout' => ($context['objet'] ?? '').' remis à '.($context['emprunteur'] ?? '?').', retour prévu le '.($context['retour_prevu'] ?? '?'),
                'inventory.finding' => ($context['campagne'] ?? '').' · '.mb_strtolower($context['resultat'] ?? '').' · '.($context['constatee'] ?? '—'),
                'box.incident' => ($context['fiche'] ?? '').' · '.($context['nature'] ?? '').' ('.mb_strtolower($context['gravité'] ?? '').') · '.($context['description'] ?? ''),
                'box.incident_resolved' => ($context['fiche'] ?? '').' · '.($context['mesure'] ?? ''),
                'loan.return' => ($context['objet'] ?? '').' rendu par '.($context['emprunteur'] ?? '?').' · état : '.($context['etat'] ?? '?'),
                default => implode(' · ', array_map(fn ($k, $v) => "{$k} : {$v}", array_keys($context), $context)),
            };

            return [
                'id' => $e->id,
                'kind' => $kind,
                'title' => $title,
                'detail' => $detail,
                'actor' => $names[$e->actor_id] ?? $e->actor_label,
                'occurred_at' => $e->occurred_at->toIso8601ZuluString(),
            ];
        }, $events);

        $hasCreation = array_filter($events, fn (AuditEvent $e) => $e->action === $creationAction) !== [];
        if (! $hasCreation && count($events) < self::LIMIT) {
            $out[] = ['id' => 'creation', 'kind' => 'create', 'title' => 'Création', 'detail' => $creationDetail, 'actor' => $owner ?? 'Reprise', 'occurred_at' => $createdAt->toIso8601ZuluString()];
        }

        return $out;
    }
}
