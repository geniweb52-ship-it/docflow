<?php

namespace App\Modules\Documents\Models;

use App\Modules\Archives\Models\Folder;
use App\Modules\Classification\Models\ConfidentialityLevel;
use App\Modules\Classification\Models\DocumentType;
use App\Modules\Identity\Models\User;
use App\Modules\Organization\Models\Service;
use App\Support\Models\HasAuthors;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Lot d'import (DIG-008) : paramètres communs à tous ses fichiers et liste des fichiers attendus.
 *
 * @property string $id
 * @property string $reference
 * @property string $label
 * @property string $status
 * @property string $document_type_id
 * @property string $service_id
 * @property string $confidentiality_level_id
 * @property string|null $folder_id
 * @property Carbon $document_date
 * @property array<string, string> $metadata
 * @property Carbon|null $closed_at
 * @property string|null $created_by
 * @property Carbon $created_at
 * @property-read DocumentType $type
 * @property-read Service $service
 * @property-read ConfidentialityLevel $level
 * @property-read Folder|null $folder
 * @property-read User|null $creator
 * @property-read Collection<int, ImportBatchItem> $items
 */
class ImportBatch extends Model
{
    use HasAuthors, HasUuids;

    public const OPEN = 'en_cours';

    public const CLOSED = 'clos';

    protected $fillable = [
        'reference', 'label', 'status', 'document_type_id', 'service_id', 'confidentiality_level_id',
        'folder_id', 'document_date', 'metadata', 'closed_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['document_date' => 'date', 'metadata' => 'array', 'closed_at' => 'datetime'];
    }

    /** @return BelongsTo<DocumentType, $this> */
    public function type(): BelongsTo
    {
        return $this->belongsTo(DocumentType::class, 'document_type_id');
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** @return BelongsTo<ConfidentialityLevel, $this> */
    public function level(): BelongsTo
    {
        return $this->belongsTo(ConfidentialityLevel::class, 'confidentiality_level_id');
    }

    /** @return BelongsTo<Folder, $this> */
    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<ImportBatchItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(ImportBatchItem::class);
    }

    public function isOpen(): bool
    {
        return $this->status === self::OPEN;
    }

    /** Ex. LOT-2026-0007. */
    public static function referenceFor(int $year, int $number): string
    {
        return sprintf('LOT-%d-%04d', $year, $number);
    }
}
