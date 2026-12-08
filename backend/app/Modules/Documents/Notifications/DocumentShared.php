<?php

namespace App\Modules\Documents\Notifications;

use App\Modules\Documents\Models\DocumentShare;
use App\Support\Notifications\AppNotification;

/** Un collègue a partagé un document avec la personne (GED-005). Ni intitulé ni message : seulement la référence. */
class DocumentShared extends AppNotification
{
    public function __construct(private readonly DocumentShare $share) {}

    /** @return array{title: string, body: string, href: string} */
    public function toArray(object $notifiable): array
    {
        $document = $this->share->document;
        $by = $this->share->sharer->name ?? 'Un collègue';

        return [
            'title' => "Document partagé — {$document->reference}",
            'body' => "{$by} a partagé ce document avec vous, en consultation jusqu’au {$this->share->expires_at->format('d/m/Y')}.",
            'href' => "/documents/{$document->id}",
        ];
    }
}
