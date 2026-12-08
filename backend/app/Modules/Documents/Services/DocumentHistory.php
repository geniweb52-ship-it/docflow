<?php

namespace App\Modules\Documents\Services;

use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Documents\Models\Document;
use App\Modules\Identity\Models\User;

/**
 * Historique d'un document, lu dans le journal d'audit : dépôt, analyse antivirus, modifications,
 * versions, téléchargements. Les consultations ne sont pas reprises (bruit).
 */
class DocumentHistory
{
    private const LIMIT = 50;

    /**
     * @return list<array{id: string, kind: string, title: string, detail: string, actor: string, occurred_at: string}>
     */
    public function for(Document $document): array
    {
        $events = AuditEvent::query()
            ->where('object_type', 'document')->where('object_id', $document->id)
            ->where('action', '!=', 'document.view')
            ->orderByDesc('seq')->limit(self::LIMIT)->get();
        $names = User::query()->whereIn('id', $events->pluck('actor_id')->filter()->unique())->pluck('name', 'id');

        return $events->map(function (AuditEvent $e) use ($names) {
            $context = $e->context;
            [$kind, $title, $detail] = match ($e->action) {
                'document.create' => ['create', 'Dépôt', 'Fichier : '.($context['fichier'] ?? '—')],
                'document.scan' => ['update', 'Analyse antivirus', $e->result === AuditEvent::RESULT_SUCCESS
                    ? ($context['moteur'] ?? '').' : '.($context['resultat'] ?? '').', fichier sorti de quarantaine'
                    : ($context['resultat'] ?? $context['erreur'] ?? 'analyse en échec')],
                'document.version' => ['update', 'Version '.($context['version'] ?? ''), $context['commentaire'] ?? ''],
                'document.download' => ['update', 'Téléchargement', 'Version '.($context['version'] ?? '')],
                // La référence du document lié reste dans le journal d'audit : elle peut être hors du périmètre du lecteur
                'document.relate' => ['update', 'Relation ajoutée', $context['relation'] ?? ''],
                'document.unrelate' => ['update', 'Relation retirée', $context['relation'] ?? ''],
                'document.integrity' => ['update', 'Contrôle d’intégrité', $context['resultat'] ?? ''],
                default => ['update', $this->updateTitle($context), implode(' · ', array_map(fn ($k, $v) => "{$k} : {$v}", array_keys($context), $context))],
            };

            return [
                'id' => $e->id,
                'kind' => $kind,
                'title' => $title,
                'detail' => $detail,
                'actor' => $e->actor_id !== null ? ($names[$e->actor_id] ?? $e->actor_label) : 'Système',
                'occurred_at' => $e->occurred_at->toIso8601ZuluString(),
            ];
        })->values()->all();
    }

    /** @param  array<string, string>  $context */
    private function updateTitle(array $context): string
    {
        return match (true) {
            ($context['statut'] ?? null) === 'valide' => 'Validation',
            ($context['gel_juridique'] ?? null) === 'oui' => 'Gel juridique posé',
            ($context['gel_juridique'] ?? null) === 'non' => 'Gel juridique levé',
            default => 'Modification',
        };
    }
}
