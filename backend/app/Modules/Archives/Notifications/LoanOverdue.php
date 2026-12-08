<?php

namespace App\Modules\Archives\Notifications;

use App\Modules\Archives\Models\Loan;
use App\Support\Notifications\AppNotification;

/** Relance d'un emprunteur dont le prêt a dépassé son échéance (notification in-app). */
class LoanOverdue extends AppNotification
{
    public function __construct(private readonly Loan $loan) {}

    /** @return array{title: string, body: string, href: string} */
    public function toArray(object $notifiable): array
    {
        $object = $this->loan->folder ?? $this->loan->box;

        return [
            'title' => "Prêt {$this->loan->reference} en retard",
            'body' => "Merci de rapporter {$object->reference} au service des archives (retour prévu le {$this->loan->due_at->format('d/m/Y')}).",
            'href' => '/archives/prets?tab=miennes',
            'loan_id' => $this->loan->id,
        ];
    }
}
