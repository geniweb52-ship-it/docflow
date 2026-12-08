<?php

namespace Database\Seeders;

use App\Modules\Identity\Models\User;
use App\Modules\Retention\Models\Disposal;
use App\Modules\Retention\Models\RetentionRule;
use App\Modules\Retention\Services\RetentionSchedule;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Proposition d'élimination de démonstration : dix éléments échus, proposés par l'archiviste,
 * en attente des deux validations (responsable des archives, direction). Ne fait rien si une existe.
 */
class DemoDisposalSeeder extends Seeder
{
    public function run(RetentionSchedule $schedule): void
    {
        if (Disposal::query()->exists()) {
            return;
        }
        $author = User::query()->where('username', 'o.gueye')->first();
        if ($author === null) {
            return;
        }

        $now = Carbon::now();
        $items = collect($schedule->itemsFor($author))
            ->filter(fn (array $i) => $i['object_type'] === 'box' && $i['due_at']->lte($now) && $i['final_disposition'] === RetentionRule::DISPOSITION_ELIMINATION)
            ->sortBy('reference')->take(10)->values();
        if ($items->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($items, $author, $now) {
            $disposal = Disposal::query()->create([
                'reference' => Disposal::referenceFor($now->year, (int) DB::scalar("select nextval('disposal_number_seq')")),
                'title' => "Élimination — {$items->count()} boîtes échues",
                'status' => Disposal::PENDING,
                'required_approvals' => 2,
            ]);
            $disposal->forceFill(['created_by' => $author->id, 'updated_by' => $author->id])->save();
            $disposal->items()->createMany($items->map(fn (array $i) => [
                'object_type' => $i['object_type'], 'object_id' => $i['object_id'], 'reference' => $i['reference'],
                'title' => $i['title'], 'service' => $i['service'], 'due_at' => $i['due_at'],
            ])->all());
        });
    }
}
