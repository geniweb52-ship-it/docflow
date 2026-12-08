<?php

namespace App\Modules\Documents\Models;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Commentaire sur un document (§4.5). Non modifiable ; son auteur peut le retirer : le texte disparaît,
 * la trace « commentaire retiré » reste.
 *
 * @property string $id
 * @property string $document_id
 * @property string|null $author_id
 * @property string $body
 * @property Carbon|null $deleted_at
 * @property Carbon $created_at
 * @property-read Document $document
 * @property-read User|null $author
 */
class DocumentComment extends Model
{
    use HasUuids;

    protected $fillable = ['document_id', 'author_id', 'body', 'deleted_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['deleted_at' => 'datetime'];
    }

    /** @return BelongsTo<Document, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /** @return array<string, mixed> */
    public function toApi(?User $viewer): array
    {
        $deleted = $this->deleted_at !== null;

        return [
            'id' => $this->id,
            'author' => $this->author->name ?? '—',
            'body' => $deleted ? null : $this->body,
            'deleted' => $deleted,
            'created_at' => $this->created_at->toIso8601ZuluString(),
            'can_delete' => ! $deleted && $viewer !== null && $viewer->id === $this->author_id,
        ];
    }
}
