<?php

namespace App\Modules\Retention\Console;

use App\Modules\Identity\Models\User;
use App\Modules\Notification\Support\Recipients;
use App\Modules\Retention\Models\RetentionRule;
use App\Modules\Retention\Notifications\RetentionDue;
use App\Modules\Retention\Services\RetentionSchedule;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Alerte avant échéance (CDC §4.12) : chaque personne qui suit la conservation reçoit le nombre d'éléments
 * de son périmètre dont l'échéance est atteinte ou proche. Sont exclus les éléments déjà proposés,
 * sous gel juridique ou à conserver définitivement. Aucune élimination n'est déclenchée.
 */
class NotifyRetentionDue extends Command
{
    protected $signature = 'retention:notify-due {--days=90 : Horizon des échéances à venir, en jours}';

    protected $description = 'Signale les échéances de conservation atteintes ou proches';

    public function handle(RetentionSchedule $schedule): int
    {
        $days = max(1, (int) $this->option('days'));
        $now = Carbon::now();
        $horizon = $now->copy()->addDays($days);
        $notified = 0;

        foreach (Recipients::withPermission('retention.view') as $user) {
            /** @var User $user */
            $items = collect($schedule->itemsFor($user))->reject(fn (array $i) => $i['in_proposal'] || $i['legal_hold'] || $i['final_disposition'] === RetentionRule::DISPOSITION_CONSERVATION);
            $reached = $items->filter(fn (array $i) => $i['due_at']->lte($now))->count();
            $upcoming = $items->filter(fn (array $i) => $i['due_at']->gt($now) && $i['due_at']->lte($horizon))->count();
            if ($reached + $upcoming > 0) {
                $user->notify(new RetentionDue($reached, $upcoming, $days));
                $notified++;
            }
        }
        $this->info("{$notified} personne(s) notifiée(s).");

        return self::SUCCESS;
    }
}
