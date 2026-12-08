<?php

namespace App\Modules\Identity\Notifications;

use App\Support\Notifications\AppNotification;
use Illuminate\Support\Carbon;

/** Compte verrouillé après des échecs de connexion répétés, signalé aux administrateurs (CDC §9.1). */
class AccountLocked extends AppNotification
{
    public function __construct(private readonly string $username, private readonly int $failures, private readonly Carbon $lockedUntil) {}

    /** @return array{title: string, body: string, href: string} */
    public function toArray(object $notifiable): array
    {
        $until = $this->lockedUntil->copy()->timezone((string) config('app.timezone'))->format('H:i');

        return [
            'title' => "Compte verrouillé — {$this->username}",
            'body' => "Le compte {$this->username} est verrouillé jusqu’à {$until} après {$this->failures} échecs de connexion consécutifs. Vérifiez auprès de la personne s’il s’agit bien d’elle.",
            'href' => '/admin/utilisateurs?q='.rawurlencode($this->username),
        ];
    }
}
