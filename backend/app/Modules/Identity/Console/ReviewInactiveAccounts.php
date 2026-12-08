<?php

namespace App\Modules\Identity\Console;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Identity\Notifications\InactiveAccountsToReview;
use App\Modules\Identity\Support\InactiveAccounts;
use App\Modules\Notification\Support\Recipients;
use Illuminate\Console\Command;

/**
 * Revue périodique des comptes (CDC §9.1) : signale aux administrateurs les comptes actifs sans connexion
 * depuis longtemps. Aucun compte n'est suspendu automatiquement : la décision reste humaine et motivée.
 */
class ReviewInactiveAccounts extends Command
{
    protected $signature = 'users:review-inactive';

    protected $description = 'Signale aux administrateurs les comptes actifs inutilisés';

    public function handle(AuditLogger $audit): int
    {
        $count = InactiveAccounts::count();
        $days = InactiveAccounts::days();
        $audit->record('user.inactive_review', 'user', context: ['comptes' => (string) $count, 'jours' => (string) $days], system: true);

        if ($count > 0) {
            foreach (Recipients::withPermission('admin.access') as $admin) {
                $admin->notify(new InactiveAccountsToReview($count, $days));
            }
        }
        $this->info("{$count} compte(s) inactif(s) depuis {$days} jours.");

        return self::SUCCESS;
    }
}
