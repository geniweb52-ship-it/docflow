<?php

namespace App\Modules\Retention\Notifications;

use App\Modules\Retention\Models\Disposal;
use App\Support\Notifications\AppNotification;

/** Informe l'auteur d'une proposition d'élimination qu'elle a été validée ou refusée. */
class DisposalDecided extends AppNotification
{
    public function __construct(private readonly Disposal $disposal) {}

    /** @return array{title: string, body: string, href: string, disposal_id: string} */
    public function toArray(object $notifiable): array
    {
        $approved = $this->disposal->status === Disposal::APPROVED;

        return [
            'title' => "Élimination {$this->disposal->reference} ".($approved ? 'validée' : 'refusée'),
            'body' => $approved
                ? 'Les deux validations sont acquises : le bordereau est disponible et l’élimination peut être constatée.'
                : 'Un valideur a refusé la proposition ; ses éléments peuvent être proposés à nouveau.',
            'href' => '/conservation?tab=propositions',
            'disposal_id' => $this->disposal->id,
        ];
    }
}
