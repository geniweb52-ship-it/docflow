<?php

namespace App\Modules\Documents\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Fichier attendu dans un lot, identifié par son nom et sa taille : en attente, importé, doublon ou en erreur.
 *
 * @property string $id
 * @property string $import_batch_id
 * @property int $position
 * @property string $file_name
 * @property int $size
 * @property string $title
 * @property string $status
 * @property string|null $sha256
 * @property string|null $document_id
 * @property string|null $duplicate_of_id
 * @property string|null $error
 * @property Carbon|null $processed_at
 * @property-read ImportBatch $batch
 * @property-read Document|null $document
 * @property-read Document|null $duplicateOf
 */
class ImportBatchItem extends Model
{
    use HasUuids;

    public const PENDING = 'en_attente';

    public const IMPORTED = 'importe';

    public const DUPLICATE = 'doublon';

    public const FAILED = 'erreur';

    /** Libellés du rapport. */
    public const LABELS = [
        self::PENDING => 'En attente',
        self::IMPORTED => 'Importé',
        self::DUPLICATE => 'Doublon',
        self::FAILED => 'Erreur',
    ];

    protected $fillable = [
        'import_batch_id', 'position', 'file_name', 'size', 'title', 'status', 'sha256',
        'document_id', 'duplicate_of_id', 'error', 'processed_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['position' => 'integer', 'size' => 'integer', 'processed_at' => 'datetime'];
    }

    /** @return BelongsTo<ImportBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class, 'import_batch_id');
    }

    /** @return BelongsTo<Document, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /** @return BelongsTo<Document, $this> */
    public function duplicateOf(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'duplicate_of_id');
    }

    /** Un fichier importé ou reconnu comme doublon n'est plus à envoyer. */
    public function isDone(): bool
    {
        return in_array($this->status, [self::IMPORTED, self::DUPLICATE], true);
    }
}
