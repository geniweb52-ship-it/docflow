<?php

namespace App\Modules\Retention\Models;

use App\Modules\Identity\Models\User;
use App\Support\Models\HasAuthors;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Proposition d'élimination (RET-003) : en validation → validée (deux avis favorables distincts)
 * ou refusée (un avis défavorable) → exécutée (destruction constatée).
 *
 * @property string $id
 * @property string $reference
 * @property string $title
 * @property string $status
 * @property int $required_approvals
 * @property Carbon|null $executed_at
 * @property string|null $created_by
 * @property Carbon $created_at
 * @property-read User|null $creator
 * @property-read Collection<int, DisposalItem> $items
 * @property-read Collection<int, DisposalApproval> $approvals
 */
class Disposal extends Model
{
    use HasAuthors, HasUuids;

    public const PENDING = 'en_validation';

    public const APPROVED = 'validee';

    public const REJECTED = 'refusee';

    public const EXECUTED = 'executee';

    /** Une proposition en cours retient ses éléments (ils ne peuvent figurer dans une autre). */
    public const OPEN = [self::PENDING, self::APPROVED];

    protected $fillable = ['reference', 'title', 'status', 'required_approvals', 'executed_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['required_approvals' => 'integer', 'executed_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<DisposalItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(DisposalItem::class);
    }

    /** @return HasMany<DisposalApproval, $this> */
    public function approvals(): HasMany
    {
        return $this->hasMany(DisposalApproval::class);
    }

    /** Ex. PROP-2026-0013. */
    public static function referenceFor(int $year, int $number): string
    {
        return sprintf('PROP-%d-%04d', $year, $number);
    }
}
