<?php

namespace App\Modules\Documents\Notifications;

use App\Modules\Documents\Models\Document;
use App\Modules\Identity\Models\User;
use App\Support\Notifications\AppNotification;

/** Nouveau commentaire sur un document dont la personne est propriétaire (§4.5). Le texte n'est pas repris. */
class DocumentCommented extends AppNotification
{
    public function __construct(private readonly Document $document, private readonly User $author) {}

    /** @return array{title: string, body: string, href: string} */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => "Nouveau commentaire — {$this->document->reference}",
            'body' => "{$this->author->name} a commenté un document dont vous êtes propriétaire.",
            'href' => "/documents/{$this->document->id}?onglet=commentaires",
        ];
    }
}
