<?php

namespace Database\Seeders;

use App\Modules\Archives\Models\Location;
use Illuminate\Database\Seeder;

/**
 * Store de démonstration (fictif, à remplacer par le relevé réel de DCS) :
 * Usine › Store › 4 zones › rayonnages › 2 travées › 4 tablettes. Relançable sans doublon.
 */
class DemoLocationSeeder extends Seeder
{
    /** Zone, libellé, numéros de rayonnage, capacité d'une tablette. */
    private const ZONES = [
        ['A', 'Zone A', [1, 2, 3, 4, 5, 6], 8],
        ['B', 'Zone B', [7, 8, 9, 10, 11, 12], 8],
        ['C', 'Zone C', [13, 14, 15, 16, 17, 18], 8],
        ['D', 'Zone D · grands formats', [19, 20], 4],
    ];

    public function run(): void
    {
        $site = $this->place(null, 'site', 'USINE', 'Usine DCS');
        $store = $this->place($site, 'local', 'STORE', 'Store');

        foreach (self::ZONES as [$zoneCode, $zoneLabel, $racks, $shelfCapacity]) {
            $zone = $this->place($store, 'zone', $zoneCode, $zoneLabel);
            foreach ($racks as $number) {
                $rackLabel = sprintf('R%02d', $number);
                $rack = $this->place($zone, 'rayonnage', "{$zoneCode}-{$rackLabel}", $rackLabel);
                foreach ([1 => [1, 2], 2 => [3, 4]] as $bayNumber => $shelfNumbers) {
                    $bay = $this->place($rack, 'travee', "{$zoneCode}-{$rackLabel}-TR{$bayNumber}", "Travée {$bayNumber}");
                    foreach ($shelfNumbers as $shelfNumber) {
                        $this->place($bay, 'tablette', "{$zoneCode}-{$rackLabel}-T{$shelfNumber}", "T{$shelfNumber}", $shelfCapacity);
                    }
                }
            }
        }
    }

    private function place(?Location $parent, string $type, string $code, string $label, ?int $capacity = null): Location
    {
        return Location::query()->updateOrCreate(
            ['code' => $code],
            ['parent_id' => $parent?->id, 'type' => $type, 'label' => $label, 'capacity' => $capacity],
        );
    }
}
