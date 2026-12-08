<?php

namespace App\Modules\Retention\Notifications;

use App\Support\Notifications\AppNotification;

/** Récapitulatif des échéances de conservation du périmètre (CDC §4.12 : alertes avant échéance). */
class RetentionDue extends AppNotification
{
    public function __construct(private readonly int $reached, private readonly int $upcoming, private readonly int $days) {}

    /** @return array{title: string, body: string, href: string} */
    public function toArray(object $notifiable): array
    {
        $parts = [];
        if ($this->reached > 0) {
            $parts[] = $this->reached.' '.($this->reached > 1 ? 'éléments ont atteint leur' : 'élément a atteint son').' échéance et '.($this->reached > 1 ? 'peuvent' : 'peut').' être '.($this->reached > 1 ? 'examinés' : 'examiné');
        }
        if ($this->upcoming > 0) {
            $parts[] = $this->upcoming.' '.($this->upcoming > 1 ? 'l’atteindront' : 'l’atteindra')." d’ici {$this->days} jours";
        }

        return [
            'title' => 'Échéances de conservation',
            'body' => ucfirst(implode(' ; ', $parts)).'.',
            'href' => $this->reached > 0 ? '/conservation?tab=echues' : '/conservation?tab=a_venir',
        ];
    }
}
