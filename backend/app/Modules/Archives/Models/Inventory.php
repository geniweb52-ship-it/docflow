<?php

namespace App\Modules\Archives\Models;

use App\Modules\Identity\Models\User;
use App\Support\Models\HasAuthors;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Campagne d'inventaire d'une zone (PHY-007).
 *
 * @property string $id
 * @property string $reference
 * @property string $zone_id
 * @property string $zone_label
 * @property string $status
 * @property Carbon $started_at
 * @property Carbon|null $closed_at
 * @property string|null $created_by
 * @property int|null $expected_count
 * @property int|null $found_count
 * @property int|null $discrepancies_count
 * @property-read Location $zone
 * @property-read User|null $creator
 * @property-read Collection<int, InventoryFinding> $findings
 */
class Inventory extends Model
{
    use HasAuthors, HasUuids;

    public const OPEN = 'en_cours';

    public const CLOSED = 'cloturee';

    protected $fillable = ['reference', 'zone_id', 'zone_label', 'status', 'started_at', 'closed_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    /** @return BelongsTo<Location, $this> */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'zone_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<InventoryFinding, $this> */
    public function findings(): HasMany
    {
        return $this->hasMany(InventoryFinding::class);
    }

    public function isOpen(): bool
    {
        return $this->status === self::OPEN;
    }

    /**
     * Compteurs de la campagne : attendues (liste figée), constatées (conformes ou hors place) et écarts.
     * Tant que la campagne est ouverte, une boîte non encore scannée n'est pas un écart.
     *
     * @param  Builder<Inventory>  $query
     */
    public function scopeWithTotals(Builder $query): void
    {
        $query->withCount([
            'findings as expected_count' => fn (Builder $q) => $q->where('expected', true),
            'findings as found_count' => fn (Builder $q) => $q->whereIn('result', [InventoryFinding::CONFORM, InventoryFinding::MISPLACED]),
            'findings as discrepancies_count' => fn (Builder $q) => $q->where('result', '!=', InventoryFinding::CONFORM)
                ->where(fn (Builder $w) => $w->whereNotNull('scanned_at')->orWhere('inventories.status', self::CLOSED)),
        ]);
    }

    /** Ex. INV-2026-08. */
    public static function referenceFor(int $year, int $number): string
    {
        return sprintf('INV-%d-%02d', $year, $number);
    }
}
