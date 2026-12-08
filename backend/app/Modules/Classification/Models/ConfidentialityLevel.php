<?php

namespace App\Modules\Classification\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Niveau de confidentialité (Public < Interne < Confidentiel < Secret). Le rang sert à comparer
 * le niveau d'un objet au maximum autorisé d'un utilisateur (CDC §6.2).
 *
 * @property string $id
 * @property string $code
 * @property string $label
 * @property int $rank
 * @property string $description
 */
class ConfidentialityLevel extends Model
{
    use HasUuids;

    protected $fillable = ['code', 'label', 'rank', 'description'];

    protected function casts(): array
    {
        return ['rank' => 'integer'];
    }

    public static function rankOf(string $code): ?int
    {
        return static::query()->where('code', $code)->value('rank');
    }
}
