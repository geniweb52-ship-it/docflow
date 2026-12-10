<?php

namespace App\Modules\Archives\Models;

use App\Support\Models\HasAuthors;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Emplacement physique du Store (PHY-001).
 *
 * @property string $id
 * @property string|null $parent_id
 * @property string $type
 * @property string $code
 * @property string $label
 * @property int|null $capacity
 */
class Location extends Model
{
    use HasAuthors, HasUuids;

    /** Type de niveau créé sous chaque type (la tablette est le dernier niveau). */
    public const CHILD_TYPE = [
        'site' => 'local',
        'local' => 'zone',
        'zone' => 'rayonnage',
        'rayonnage' => 'travee',
        'travee' => 'tablette',
    ];

    public const TYPE_SITE = 'site';

    public const TYPE_SHELF = 'tablette';

    protected $fillable = ['parent_id', 'type', 'code', 'label', 'capacity'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['capacity' => 'integer'];
    }

    /** @return BelongsTo<Location, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<Location, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function childType(): ?string
    {
        return self::CHILD_TYPE[$this->type] ?? null;
    }

    public function isShelf(): bool
    {
        return $this->type === self::TYPE_SHELF;
    }
}
