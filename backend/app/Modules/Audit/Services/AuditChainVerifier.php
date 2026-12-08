<?php

namespace App\Modules\Audit\Services;

use App\Modules\Audit\Models\AuditEvent;

/**
 * Recalcule la chaîne d'empreintes du journal (commande audit:verify et GET /audit-events/verify).
 */
class AuditChainVerifier
{
    /**
     * @return array{valid: bool, checked: int, broken_at: string|null, broken_seq: int|null, reason: string|null}
     */
    public function verify(int $chunk = 1000): array
    {
        $prev = AuditLogger::GENESIS;
        $checked = 0;
        $broken = null;

        AuditEvent::query()->orderBy('seq')->chunk($chunk, function ($events) use (&$prev, &$checked, &$broken) {
            foreach ($events as $event) {
                /** @var AuditEvent $event */
                if ($event->prev_hash !== $prev) {
                    $broken = [$event, 'Lien rompu avec la ligne précédente (ligne supprimée ou insérée).'];

                    return false;
                }
                if (! hash_equals(AuditLogger::hash($event), $event->hash)) {
                    $broken = [$event, 'Contenu modifié après écriture.'];

                    return false;
                }
                $prev = $event->hash;
                $checked++;
            }

            return true;
        });

        return [
            'valid' => $broken === null,
            'checked' => $checked,
            'broken_at' => $broken ? (string) $broken[0]->id : null,
            'broken_seq' => $broken ? $broken[0]->seq : null,
            'reason' => $broken[1] ?? null,
        ];
    }
}
