<?php

namespace Database\Seeders;

use App\Modules\Archives\Models\Folder;
use App\Modules\Archives\Models\Loan;
use App\Modules\Identity\Models\User;
use App\Modules\Organization\Models\Service;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Prêts de démonstration sur des dossiers d'Achats et de Comptabilité : une demande, un prêt approuvé,
 * deux sortis (dont un en retard) et un retourné. Ne fait rien si des prêts existent.
 */
class DemoLoanSeeder extends Seeder
{
    public function run(): void
    {
        if (Loan::query()->exists()) {
            return;
        }
        $users = User::query()->whereIn('username', ['f.sarr', 'k.ba', 'a.ndiaye'])->pluck('id', 'username');
        if (count($users) < 3) {
            return;
        }

        $folders = fn (string $service) => Folder::query()->where('status', 'en_place')
            ->whereHas('box', fn ($q) => $q->where('service_id', Service::query()->where('code', $service)->value('id')))
            ->orderBy('reference')->limit(3)->get();
        $ach = $folders('ACH');
        $cpt = $folders('CPT');
        $now = Carbon::now();

        $loans = [
            [$ach[0] ?? null, 'f.sarr', Loan::REQUESTED, 'Contrôle des engagements', -2, 12],
            [$ach[1] ?? null, 'f.sarr', Loan::APPROVED, 'Litige fournisseur', -4, 10],
            [$ach[2] ?? null, 'f.sarr', Loan::OUT, 'Préparation du budget', -12, 6],
            [$cpt[0] ?? null, 'k.ba', Loan::OUT, 'Audit annuel', -25, -3],
            [$cpt[1] ?? null, 'k.ba', Loan::RETURNED, 'Vérification de garantie', -40, -20],
        ];

        DB::transaction(function () use ($loans, $users, $now) {
            foreach ($loans as [$folder, $requester, $status, $reason, $requestedDaysAgo, $dueInDays]) {
                if ($folder === null) {
                    continue;
                }
                $requested = $now->copy()->addDays($requestedDaysAgo);
                Loan::query()->create([
                    'reference' => Loan::referenceFor($now->year, 300 + (int) DB::scalar("select nextval('loan_number_seq')")),
                    'box_id' => $folder->box_id,
                    'folder_id' => $folder->id,
                    'requester_id' => $users[$requester],
                    'approver_id' => $status === Loan::REQUESTED ? null : $users['a.ndiaye'],
                    'reason' => $reason,
                    'status' => $status,
                    'requested_at' => $requested,
                    'out_at' => in_array($status, [Loan::OUT, Loan::RETURNED], true) ? $requested->copy()->addDay() : null,
                    'due_at' => $now->copy()->addDays($dueInDays)->endOfDay(),
                    'returned_at' => $status === Loan::RETURNED ? $now->copy()->addDays($dueInDays - 2) : null,
                    'return_condition' => $status === Loan::RETURNED ? 'Bon' : null,
                ]);
                if ($status === Loan::OUT) {
                    $folder->forceFill(['status' => 'prete'])->save();
                }
            }
        });
    }
}
