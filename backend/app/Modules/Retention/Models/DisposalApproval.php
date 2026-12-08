<?php

namespace App\Modules\Retention\Models;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Avis d'un valideur sur une proposition d'élimination, avec son motif.
 *
 * @property string $id
 * @property string $disposal_id
 * @property string|null $approver_id
 * @property string $decision
 * @property string $comment
 * @property Carbon $decided_at
 * @property-read User|null $approver
 */
class DisposalApproval extends Model
{
    use HasUuids;

    public const APPROVE = 'approuve';

    public const REJECT = 'refuse';

    protected $fillable = ['disposal_id', 'approver_id', 'decision', 'comment', 'decided_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }
}
