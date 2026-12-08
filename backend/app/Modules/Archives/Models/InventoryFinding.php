<?php

namespace App\Modules\Archives\Models;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Constat d'une boîte dans une campagne : attendue (liste figée) ou scannée en plus.
 *
 * @property string $id
 * @property string $inventory_id
 * @property string|null $box_id
 * @property string $code
 * @property bool $expected
 * @property string|null $title
 * @property string|null $expected_location_id
 * @property string|null $expected_label
 * @property string|null $found_location_id
 * @property string|null $found_label
 * @property string $result
 * @property Carbon|null $scanned_at
 * @property string|null $scanned_by
 * @property-read User|null $scanner
 */
class InventoryFinding extends Model
{
    use HasUuids;

    public const CONFORM = 'conforme';

    public const MISSING = 'manquant';

    public const MISPLACED = 'hors_place';

    public const UNKNOWN = 'inconnu';

    /** Libellés du rapport d'écarts. */
    public const LABELS = [
        self::CONFORM => 'Conforme',
        self::MISSING => 'Non localisé',
        self::MISPLACED => 'Hors place',
        self::UNKNOWN => 'Inconnu',
    ];

    protected $fillable = [
        'inventory_id', 'box_id', 'code', 'expected', 'title', 'expected_location_id', 'expected_label',
        'found_location_id', 'found_label', 'result', 'scanned_at', 'scanned_by',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['expected' => 'boolean', 'scanned_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function scanner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'scanned_by');
    }
}
