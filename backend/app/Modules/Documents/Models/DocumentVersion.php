<?php

namespace App\Modules\Documents\Models;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Version d'un document : un fichier stocké hors de la racine web, avec son empreinte SHA-256 (DIG-005).
 * Son identifiant sert d'identifiant de fichier côté API (/files/{id}/preview|download).
 *
 * @property string $id
 * @property string $document_id
 * @property int $version_no
 * @property bool $is_current
 * @property string $path
 * @property string $original_name
 * @property string $mime
 * @property int $size
 * @property string $sha256
 * @property string $comment
 * @property string|null $author_id
 * @property string $av_status
 * @property string $ocr_status
 * @property string|null $ocr_text
 * @property string|null $ocr_language
 * @property string|null $ocr_engine
 * @property Carbon|null $ocr_processed_at
 * @property string|null $ocr_error
 * @property string|null $derivative_path
 * @property Carbon|null $integrity_checked_at
 * @property bool $integrity_ok
 * @property Carbon $created_at
 * @property-read Document $document
 * @property-read User|null $author
 */
class DocumentVersion extends Model
{
    use HasUuids;

    public const AV_PENDING = 'en_attente';

    public const AV_CLEAN = 'sain';

    public const AV_INFECTED = 'infecte';

    protected $fillable = [
        'document_id', 'version_no', 'is_current', 'path', 'original_name', 'mime', 'size', 'sha256', 'comment',
        'author_id', 'av_status', 'ocr_status', 'integrity_checked_at', 'integrity_ok',
        'ocr_text', 'ocr_language', 'ocr_engine', 'ocr_processed_at', 'ocr_error', 'derivative_path',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'version_no' => 'integer', 'is_current' => 'boolean', 'size' => 'integer',
            'integrity_checked_at' => 'datetime', 'integrity_ok' => 'boolean', 'ocr_processed_at' => 'datetime',
        ];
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
}
