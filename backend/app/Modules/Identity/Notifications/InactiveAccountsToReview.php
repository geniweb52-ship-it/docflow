<?php

namespace App\Modules\Identity\Notifications;

use App\Support\Notifications\AppNotification;

/** Revue périodique : comptes actifs sans connexion récente (CDC §9.1). */
class InactiveAccountsToReview extends AppNotification
{
    public function __construct(private readonly int $count, private readonly int $days) {}

    /** @return array{title: string, body: string, href: string} */
    public function toArray(object $notifiable): array
    {
        $accounts = $this->count > 1 ? "{$this->count} comptes actifs n’ont" : '1 compte actif n’a';

        return [
            'title' => 'Revue des comptes inactifs',
            'body' => "{$accounts} pas été utilisé".($this->count > 1 ? 's' : '')." depuis {$this->days} jours. Suspendez ceux qui ne sont plus nécessaires.",
            'href' => '/admin/utilisateurs?inactive=1',
        ];
    }
}
