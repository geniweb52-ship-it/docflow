<?php

namespace App\Modules\Archives\Models;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Prêt d'une boîte entière (folder_id nul) ou d'un dossier de cette boîte (PHY-006).
 *
 * @property string $id
 * @property string $reference
 * @property string $box_id
 * @property string|null $folder_id
 * @property string $requester_id
 * @property string|null $approver_id
 * @property string $reason
 * @property string $status
 * @property Carbon $requested_at
 * @property Carbon|null $out_at
 * @property Carbon $due_at
 * @property Carbon|null $returned_at
 * @property string|null $return_condition
 * @property string|null $decision_comment
 * @property-read Box $box
 * @property-read Folder|null $folder
 * @property-read User $requester
 * @property-read User|null $approver
 */
class Loan extends Model
{
    use HasUuids;

    public const REQUESTED = 'demande';

    public const APPROVED = 'approuve';

    public const REJECTED = 'refuse';

    public const OUT = 'sorti';

    public const RETURNED = 'retourne';

    /** Statut affiché d'un prêt sorti dont l'échéance est passée (jamais stocké). */
    public const OVERDUE = 'en_retard';

    /** Un objet ne peut avoir qu'un prêt actif à la fois. */
    public const ACTIVE = [self::REQUESTED, self::APPROVED, self::OUT];

    /** Prêt maximal, en jours (aligné sur le formulaire). */
    public const MAX_DAYS = 60;

    protected $fillable = [
        'reference', 'box_id', 'folder_id', 'requester_id', 'approver_id', 'reason', 'status',
        'requested_at', 'out_at', 'due_at', 'returned_at', 'return_condition', 'decision_comment',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['requested_at' => 'datetime', 'out_at' => 'datetime', 'due_at' => 'datetime', 'returned_at' => 'datetime'];
    }

    /** @return BelongsTo<Box, $this> */
    public function box(): BelongsTo
    {
        return $this->belongsTo(Box::class);
    }

    /** @return BelongsTo<Folder, $this> */
    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }

    /** Libellés des statuts affichés (exports). */
    public const STATUS_LABELS = [
        self::REQUESTED => 'Demandé', self::APPROVED => 'Approuvé', self::REJECTED => 'Refusé',
        self::OUT => 'Sorti', self::RETURNED => 'Retourné', self::OVERDUE => 'En retard',
    ];

    /** Jours calendaires de retard : de l'échéance au retour, ou à aujourd'hui si le prêt est encore sorti. */
    public function daysLate(): int
    {
        $end = $this->returned_at ?? ($this->status === self::OUT ? Carbon::now() : null);
        if ($end === null || $end->lte($this->due_at)) {
            return 0;
        }
        $tz = (string) config('app.timezone');

        return (int) $this->due_at->copy()->timezone($tz)->startOfDay()->diffInDays($end->copy()->timezone($tz)->startOfDay(), true);
    }

    public function displayStatus(): string
    {
        return $this->status === self::OUT && $this->due_at->isPast() ? self::OVERDUE : $this->status;
    }

    /**
     * Prêts sortis dont l'échéance est passée.
     *
     * @param  Builder<Loan>  $query
     */
    public function scopeOverdue(Builder $query): void
    {
        $query->where('status', self::OUT)->where('due_at', '<', Carbon::now());
    }

    /** Ex. PRT-2026-0301. */
    public static function referenceFor(int $year, int $number): string
    {
        return sprintf('PRT-%d-%04d', $year, $number);
    }
}
