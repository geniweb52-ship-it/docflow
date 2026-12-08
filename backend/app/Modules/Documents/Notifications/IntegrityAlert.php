<?php

namespace App\Modules\Documents\Notifications;

use App\Modules\Documents\Models\DocumentVersion;
use App\Support\Notifications\AppNotification;

/** Le contrôle périodique a trouvé un fichier absent ou dont l'empreinte SHA-256 a changé (DIG-003). */
class IntegrityAlert extends AppNotification
{
    public function __construct(private readonly DocumentVersion $version) {}

    /** @return array{title: string, body: string, href: string, version_id: string} */
    public function toArray(object $notifiable): array
    {
        $document = $this->version->document;

        return [
            'title' => "Alerte d’intégrité — {$document->reference}",
            'body' => "Le fichier de la version {$this->version->version_no} est absent ou ne correspond plus à son empreinte SHA-256.",
            'href' => "/documents/{$document->id}",
            'version_id' => $this->version->id,
        ];
    }
}
