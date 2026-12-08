<?php

namespace App\Modules\Archives\Models;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Fiche d'incident matériel rattachée à une boîte (PHY-009). Ouverte au signalement, close avec la mesure prise.
 *
 * @property string $id
 * @property string $reference
 * @property string $box_id
 * @property string|null $folder_id
 * @property string $type
 * @property string $severity
 * @property string $description
 * @property string|null $immediate_action
 * @property string $status
 * @property string|null $reported_by
 * @property Carbon $reported_at
 * @property string|null $resolution
 * @property string|null $resolved_by
 * @property Carbon|null $resolved_at
 * @property-read Box $box
 * @property-read Folder|null $folder
 * @property-read User|null $reporter
 * @property-read User|null $resolver
 */
class BoxIncident extends Model
{
    use HasUuids;

    public const OPEN = 'ouverte';

    public const RESOLVED = 'traitee';

    public const STATUS_LABELS = [self::OPEN => 'Ouverte', self::RESOLVED => 'Traitée'];

    /** Natures d'incident citées par le cahier des charges (PHY-009), plus « autre ». */
    public const TYPES = [
        'humidite' => 'Humidité',
        'poussiere' => 'Poussière',
        'dechirure' => 'Déchirure',
        'infestation' => 'Infestation',
        'emballage' => 'Emballage défectueux',
        'autre' => 'Autre',
    ];

    public const SEVERITIES = ['mineure' => 'Mineure', 'majeure' => 'Majeure', 'critique' => 'Critique'];

    protected $fillable = [
        'reference', 'box_id', 'folder_id', 'type', 'severity', 'description', 'immediate_action',
        'status', 'reported_by', 'reported_at', 'resolution', 'resolved_by', 'resolved_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['reported_at' => 'datetime', 'resolved_at' => 'datetime'];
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
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    /** @return BelongsTo<User, $this> */
    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    /** Ex. année 2026, numéro 7 → INC-2026-0007. */
    public static function referenceFor(int $year, int $number): string
    {
        return sprintf('INC-%d-%04d', $year, $number);
    }

    /** @return array<string, mixed> */
    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'type' => $this->type,
            'type_label' => self::TYPES[$this->type] ?? $this->type,
            'severity' => $this->severity,
            'severity_label' => self::SEVERITIES[$this->severity] ?? $this->severity,
            'description' => $this->description,
            'immediate_action' => $this->immediate_action,
            'folder' => $this->folder !== null ? ['id' => $this->folder->id, 'reference' => $this->folder->reference, 'title' => $this->folder->title] : null,
            'status' => $this->status,
            'status_label' => self::STATUS_LABELS[$this->status] ?? $this->status,
            'reported_by' => $this->reporter->name ?? '—',
            'reported_at' => $this->reported_at->toIso8601ZuluString(),
            'resolution' => $this->resolution,
            'resolved_by' => $this->resolver?->name,
            'resolved_at' => $this->resolved_at?->toIso8601ZuluString(),
        ];
    }
}
