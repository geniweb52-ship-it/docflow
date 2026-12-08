<?php

namespace App\Modules\Audit\Console;

use App\Modules\Audit\Services\AuditChainVerifier;
use Illuminate\Console\Command;

class VerifyAuditChain extends Command
{
    protected $signature = 'audit:verify';

    protected $description = 'Vérifie que le journal d’audit n’a pas été modifié (chaîne de hachages SHA-256)';

    public function handle(AuditChainVerifier $verifier): int
    {
        $r = $verifier->verify();
        if ($r['valid']) {
            $this->info("Chaîne intègre : {$r['checked']} évènements vérifiés.");

            return self::SUCCESS;
        }
        $this->error("Chaîne rompue à l’évènement n° {$r['broken_seq']} ({$r['broken_at']}) : {$r['reason']}");
        $this->line("{$r['checked']} évènements vérifiés avant la rupture.");

        return self::FAILURE;
    }
}
