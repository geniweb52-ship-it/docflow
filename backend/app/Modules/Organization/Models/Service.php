<?php

namespace App\Modules\Organization\Models;

use App\Modules\Identity\Models\User;
use App\Support\Models\HasAuthors;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Service de DCS (arborescence organisationnelle, CDC §5.2).
 *
 * @property string $id
 * @property string $code
 * @property string $name
 * @property string $direction
 * @property string|null $parent_id
 * @property bool $active
 */
class Service extends Model
{
    use HasAuthors, HasUuids, SoftDeletes;

    protected $fillable = ['code', 'name', 'direction', 'parent_id', 'active'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    /** @return BelongsTo<Service, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
