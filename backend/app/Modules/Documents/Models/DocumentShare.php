<?php

namespace App\Modules\Documents\Models;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Partage interne d'un document avec un collègue nommé (GED-005) : consultation seule, limitée dans le temps,
 * jamais au-dessus du niveau de confidentialité maximal du destinataire.
 *
 * @property string $id
 * @property string $document_id
 * @property string $recipient_id
 * @property string|null $shared_by
 * @property string|null $message
 * @property Carbon $expires_at
 * @property Carbon|null $revoked_at
 * @property string|null $revoked_by
 * @property Carbon $created_at
 * @property-read Document $document
 * @property-read User $recipient
 * @property-read User|null $sharer
 */
class DocumentShare extends Model
{
    use HasUuids;

    public const DEFAULT_DAYS = 30;

    public const MAX_DAYS = 90;

    protected $fillable = ['document_id', 'recipient_id', 'shared_by', 'message', 'expires_at', 'revoked_at', 'revoked_by'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    /** @return BelongsTo<Document, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /** @return BelongsTo<User, $this> */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    /** @return BelongsTo<User, $this> */
    public function sharer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'shared_by');
    }

    /**
     * Partages en vigueur : ni retirés ni expirés.
     *
     * @param  Builder<DocumentShare>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('revoked_at')->where('expires_at', '>', Carbon::now());
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null && $this->expires_at->isFuture();
    }

    /** @return array<string, mixed> */
    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'recipient' => ['id' => $this->recipient->id, 'name' => $this->recipient->name, 'service' => $this->recipient->service->name ?? '—'],
            'shared_by' => $this->sharer->name ?? '—',
            'message' => $this->message,
            'created_at' => $this->created_at->toIso8601ZuluString(),
            'expires_at' => $this->expires_at->toIso8601ZuluString(),
            'revoked_at' => $this->revoked_at?->toIso8601ZuluString(),
            'active' => $this->isActive(),
        ];
    }
}
