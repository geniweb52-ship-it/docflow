<?php

namespace App\Modules\Archives\Models;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Déplacement d'une boîte d'une tablette à une autre (PHY-005).
 *
 * @property string $id
 * @property string $box_id
 * @property string $from_location_id
 * @property string $to_location_id
 * @property string $from_label
 * @property string $to_label
 * @property string $reason
 * @property string $movement_type
 * @property string|null $actor_id
 * @property Carbon $moved_at
 * @property-read Box $box
 * @property-read User|null $actor
 */
class Movement extends Model
{
    use HasUuids;

    /** Types de mouvement (PHY-005). */
    public const TYPES = [
        'entree' => 'Entrée',
        'transfert' => 'Transfert',
        'sortie_temporaire' => 'Sortie temporaire',
        'retour' => 'Retour',
        'reclassement' => 'Reclassement',
        'reintegration' => 'Réintégration',
    ];

    protected $fillable = ['box_id', 'from_location_id', 'to_location_id', 'from_label', 'to_label', 'reason', 'movement_type', 'actor_id', 'moved_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['moved_at' => 'datetime'];
    }

    /** @return BelongsTo<Box, $this> */
    public function box(): BelongsTo
    {
        return $this->belongsTo(Box::class);
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
