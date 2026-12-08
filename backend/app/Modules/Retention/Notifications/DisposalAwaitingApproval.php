<?php

namespace App\Modules\Retention\Notifications;

use App\Modules\Retention\Models\Disposal;
use App\Support\Notifications\AppNotification;

/** Une proposition d'élimination attend l'avis du valideur (RET-004). Aucun contenu documentaire (WFL-004). */
class DisposalAwaitingApproval extends AppNotification
{
    public function __construct(private readonly Disposal $disposal) {}

    /** @return array{title: string, body: string, href: string, disposal_id: string} */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => "Élimination {$this->disposal->reference} à valider",
            'body' => 'Une proposition d’élimination attend votre avis (deux validations distinctes sont requises).',
            'href' => '/conservation?tab=propositions',
            'disposal_id' => $this->disposal->id,
        ];
    }
}
