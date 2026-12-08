<?php

namespace App\Modules\Identity\Console;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\TotpService;
use Illuminate\Console\Command;

/** Outil de développement : affiche le code MFA courant d'un compte de démonstration. Refusé hors local/test. */
class ShowTotpCode extends Command
{
    protected $signature = 'docflow:totp {username}';

    protected $description = 'Affiche le code MFA courant d’un compte (développement uniquement)';

    public function handle(TotpService $totp): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('Commande réservée au développement.');

            return self::FAILURE;
        }
        $user = User::query()->where('username', $this->argument('username'))->first();
        if ($user?->mfa_secret === null) {
            $this->error('Compte introuvable ou sans MFA.');

            return self::FAILURE;
        }
        $this->line($totp->currentCode($user->mfa_secret));

        return self::SUCCESS;
    }
}
