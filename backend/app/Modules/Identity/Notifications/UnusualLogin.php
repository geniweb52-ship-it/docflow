<?php

namespace App\Modules\Identity\Notifications;

use App\Support\Notifications\AppNotification;
use Illuminate\Support\Carbon;

/** Connexion réussie depuis un appareil ou un réseau inhabituel (CDC §9.1). */
class UnusualLogin extends AppNotification
{
    public function __construct(private readonly string $device, private readonly string $network, private readonly Carbon $at) {}

    /** @return array{title: string, body: string, href: string} */
    public function toArray(object $notifiable): array
    {
        $at = $this->at->copy()->timezone((string) config('app.timezone'))->format('d/m/Y à H:i');

        return [
            'title' => 'Connexion depuis un nouvel appareil',
            'body' => "Connexion à votre compte le {$at} depuis {$this->device} (réseau {$this->network}). Si ce n’était pas vous, fermez cette session depuis votre profil et changez votre mot de passe.",
            'href' => '/profil',
        ];
    }
}
