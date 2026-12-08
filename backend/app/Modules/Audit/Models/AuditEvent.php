<?php

namespace App\Modules\Audit\Models;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Ligne du journal d'audit (CDC §6.4). Jamais modifiée ni supprimée : un déclencheur PostgreSQL
 * le refuse, et `hash` chaîne chaque ligne à la précédente (`prev_hash`).
 *
 * @property string $id
 * @property int $seq
 * @property string|null $actor_id
 * @property string $actor_label
 * @property string $action
 * @property string|null $object_type
 * @property string|null $object_id
 * @property string|null $object_reference
 * @property string $result
 * @property string|null $ip
 * @property string|null $user_agent
 * @property array<string, string> $context
 * @property Carbon $occurred_at
 * @property string $prev_hash
 * @property string $hash
 */
class AuditEvent extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    public const CREATED_AT = null;

    public const RESULT_SUCCESS = 'succes';

    public const RESULT_FAILURE = 'echec';

    public const RESULT_DENIED = 'refuse';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'seq' => 'integer',
            'context' => 'array',
            'occurred_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
