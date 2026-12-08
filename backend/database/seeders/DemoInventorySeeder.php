<?php

namespace Database\Seeders;

use App\Modules\Archives\Models\Box;
use App\Modules\Archives\Models\Inventory;
use App\Modules\Archives\Models\InventoryFinding;
use App\Modules\Archives\Models\Location;
use App\Modules\Archives\Services\LocationTree;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Inventaires de démonstration : zone A clôturée sans écart, zone B en cours (70 % scannés).
 * Ne fait rien si des campagnes existent.
 */
class DemoInventorySeeder extends Seeder
{
    public function run(): void
    {
        if (Inventory::query()->exists()) {
            return;
        }
        $users = User::query()->whereIn('username', ['o.gueye', 'a.ndiaye'])->pluck('id', 'username');
        if (count($users) < 2) {
            return;
        }
        $tree = new LocationTree;

        DB::transaction(function () use ($tree, $users) {
            $this->campaign($tree, 'A', Carbon::now()->subMonth()->startOfDay()->addHours(8), 1.0, $users['o.gueye'], closed: true);
            $this->campaign($tree, 'B', Carbon::now()->subDays(6)->startOfDay()->addHours(8), 0.7, $users['a.ndiaye'], closed: false);
        });
    }

    private function campaign(LocationTree $tree, string $zoneCode, Carbon $started, float $scanned, string $actorId, bool $closed): void
    {
        $zone = Location::query()->where('type', 'zone')->where('code', $zoneCode)->first();
        if ($zone === null) {
            return;
        }
        $inventory = Inventory::query()->create([
            'reference' => Inventory::referenceFor($started->year, (int) DB::scalar("select nextval('inventory_number_seq')")),
            'zone_id' => $zone->id,
            'zone_label' => $zone->label,
            'status' => $closed ? Inventory::CLOSED : Inventory::OPEN,
            'started_at' => $started,
            'closed_at' => $closed ? $started->copy()->addHours(9) : null,
        ]);
        $inventory->forceFill(['created_by' => $actorId, 'updated_by' => $actorId])->save();

        $boxes = Box::query()->whereIn('location_id', $tree->subtreeIds($zone->id))
            ->where('status', '!=', Box::STATUS_DESTROYED)->orderBy('reference')->get();
        $limit = (int) floor($boxes->count() * $scanned);
        foreach ($boxes->values() as $k => $box) {
            $isScanned = $k < $limit;
            $label = $tree->pathLabel($box->location_id);
            InventoryFinding::query()->create([
                'inventory_id' => $inventory->id,
                'box_id' => $box->id,
                'code' => $box->reference,
                'expected' => true,
                'title' => $box->title,
                'expected_location_id' => $box->location_id,
                'expected_label' => $label,
                'found_location_id' => $isScanned ? $box->location_id : null,
                'found_label' => $isScanned ? $label : null,
                'result' => $isScanned ? InventoryFinding::CONFORM : InventoryFinding::MISSING,
                'scanned_at' => $isScanned ? $started->copy()->addMinutes(2 * $k) : null,
                'scanned_by' => $isScanned ? $actorId : null,
            ]);
        }
    }
}
