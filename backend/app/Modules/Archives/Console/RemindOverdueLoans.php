<?php

namespace App\Modules\Archives\Console;

use App\Modules\Archives\Models\Loan;
use App\Modules\Archives\Notifications\LoanOverdue;
use App\Modules\Audit\Services\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/** Relance quotidienne des emprunteurs en retard (PHY-006) ; un emprunteur n'est relancé qu'une fois par jour et par prêt. */
class RemindOverdueLoans extends Command
{
    protected $signature = 'loans:remind-overdue';

    protected $description = 'Relance par notification les emprunteurs dont le prêt a dépassé son échéance';

    public function handle(AuditLogger $audit): int
    {
        $sent = 0;
        $loans = Loan::query()->overdue()->whereNotNull('requester_id')->with(['box', 'folder', 'requester'])->get();
        foreach ($loans as $loan) {
            $alreadyToday = $loan->requester->notifications()
                ->where('type', LoanOverdue::class)
                ->where('data->loan_id', $loan->id)
                ->where('created_at', '>=', Carbon::today())
                ->exists();
            if (! $alreadyToday) {
                $loan->requester->notify(new LoanOverdue($loan));
                $sent++;
            }
        }

        if ($sent > 0) {
            $audit->record('loan.remind', 'loan', context: ['prets' => $sent, 'origine' => 'tâche planifiée'], objectReference: "{$sent} prêts", system: true);
        }
        $this->info("{$sent} relance(s) envoyée(s) sur {$loans->count()} prêt(s) en retard.");

        return self::SUCCESS;
    }
}
