<?php

namespace App\Modules\Documents\Models;

use App\Modules\Archives\Models\Folder;
use App\Modules\Classification\Models\ConfidentialityLevel;
use App\Modules\Classification\Models\DocumentType;
use App\Modules\Identity\Models\User;
use App\Modules\Organization\Models\Service;
use App\Support\Models\HasAuthors;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Document numérique (DIG-001). Visible selon le périmètre (service + niveau de confidentialité).
 * Cycle : quarantaine (analyse antivirus) → brouillon → validé ; bloqué si un virus est détecté.
 *
 * @property string $id
 * @property string $reference
 * @property string $title
 * @property string $document_type_id
 * @property string $service_id
 * @property string $confidentiality_level_id
 * @property string|null $folder_id
 * @property string $status
 * @property Carbon $document_date
 * @property array<string, string> $metadata
 * @property string|null $ocr_text
 * @property list<string> $keywords
 * @property bool $legal_hold
 * @property string|null $owner_id
 * @property string|null $created_by
 * @property string|null $updated_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read DocumentType $type
 * @property-read Service $service
 * @property-read ConfidentialityLevel $level
 * @property-read Folder|null $folder
 * @property-read User|null $owner
 * @property-read User|null $editor
 * @property-read DocumentVersion|null $currentVersion
 * @property-read Collection<int, DocumentVersion> $versions
 * @property-read Collection<int, DocumentRelation> $outgoingRelations
 * @property-read Collection<int, DocumentRelation> $incomingRelations
 */
class Document extends Model
{
    use HasAuthors, HasUuids;

    public const STATUS_QUARANTINE = 'quarantaine';

    public const STATUS_DRAFT = 'brouillon';

    public const STATUS_VALID = 'valide';

    public const STATUS_BLOCKED = 'bloque';

    public const STATUSES = [self::STATUS_QUARANTINE, self::STATUS_DRAFT, self::STATUS_VALID, self::STATUS_BLOCKED, 'archive'];

    protected $fillable = [
        'reference', 'title', 'document_type_id', 'service_id', 'confidentiality_level_id', 'folder_id',
        'status', 'document_date', 'metadata', 'legal_hold', 'owner_id', 'keywords',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['document_date' => 'date', 'metadata' => 'array', 'legal_hold' => 'boolean', 'keywords' => 'array'];
    }

    /**
     * Mots-clés nettoyés (GED-001) : espaces réduits, doublons retirés sans tenir compte de la casse, 20 au plus.
     *
     * @param  iterable<mixed>  $raw
     * @return list<string>
     */
    public static function cleanKeywords(iterable $raw): array
    {
        $out = [];
        foreach ($raw as $k) {
            $k = trim(preg_replace('/\s+/u', ' ', (string) $k) ?? '');
            if ($k !== '' && ! in_array(mb_strtolower($k), array_map(mb_strtolower(...), $out), true)) {
                $out[] = mb_substr($k, 0, 60);
            }
        }

        return array_slice($out, 0, 20);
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
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return BelongsTo<User, $this> */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** @return HasMany<DocumentRelation, $this> Relations dont ce document est la source. */
    public function outgoingRelations(): HasMany
    {
        return $this->hasMany(DocumentRelation::class, 'source_id');
    }

    /** @return HasMany<DocumentRelation, $this> Relations dont ce document est la cible. */
    public function incomingRelations(): HasMany
    {
        return $this->hasMany(DocumentRelation::class, 'target_id');
    }

    /** @return HasMany<DocumentShare, $this> */
    public function shares(): HasMany
    {
        return $this->hasMany(DocumentShare::class);
    }

    /** @return HasMany<DocumentComment, $this> */
    public function comments(): HasMany
    {
        return $this->hasMany(DocumentComment::class);
    }

    /** @return HasMany<DocumentVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(DocumentVersion::class);
    }

    /** @return HasOne<DocumentVersion, $this> */
    public function currentVersion(): HasOne
    {
        return $this->hasOne(DocumentVersion::class)->where('is_current', true);
    }

    /**
     * Documents du périmètre de l'utilisateur : service autorisé et niveau inférieur ou égal (CDC §6.2).
     *
     * @param  Builder<Document>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->whereExists(fn ($q) => $q->select(DB::raw(1))
            ->from('user_scopes')
            ->join('confidentiality_levels as scope_level', 'scope_level.id', '=', 'user_scopes.confidentiality_level_id')
            ->join('confidentiality_levels as doc_level', 'doc_level.id', '=', 'documents.confidentiality_level_id')
            ->where('user_scopes.user_id', $user->getKey())
            ->whereColumn('user_scopes.service_id', 'documents.service_id')
            ->whereColumn('doc_level.rank', '<=', 'scope_level.rank'));
    }

    public function isVisibleTo(User $user): bool
    {
        return self::query()->whereKey($this->getKey())->visibleTo($user)->exists();
    }

    /**
     * Documents partagés avec l'utilisateur (GED-005) : partage en vigueur et niveau du document au plus égal
     * au niveau maximal de ses périmètres (revérifié à chaque lecture, au cas où ses droits auraient baissé).
     *
     * @param  Builder<Document>  $query
     */
    public function scopeSharedWith(Builder $query, User $user): void
    {
        $query->whereExists(fn ($q) => $q->select(DB::raw(1))
            ->from('document_shares')
            ->whereColumn('document_shares.document_id', 'documents.id')
            ->where('document_shares.recipient_id', $user->getKey())
            ->whereNull('document_shares.revoked_at')
            ->where('document_shares.expires_at', '>', Carbon::now()))
            ->whereExists(fn ($q) => $q->select(DB::raw(1))
                ->from('user_scopes')
                ->join('confidentiality_levels as scope_level', 'scope_level.id', '=', 'user_scopes.confidentiality_level_id')
                ->join('confidentiality_levels as doc_level', 'doc_level.id', '=', 'documents.confidentiality_level_id')
                ->where('user_scopes.user_id', $user->getKey())
                ->whereColumn('doc_level.rank', '<=', 'scope_level.rank'));
    }

    /** Consultation seule permise par un partage en vigueur, hors périmètre. */
    public function isSharedWith(User $user): bool
    {
        return self::query()->whereKey($this->getKey())->sharedWith($user)->exists();
    }

    /** Rang du niveau de confidentialité le plus élevé que l'utilisateur peut consulter, tous services confondus. */
    public static function maxRankOf(User $user): int
    {
        return (int) DB::table('user_scopes')
            ->join('confidentiality_levels', 'confidentiality_levels.id', '=', 'user_scopes.confidentiality_level_id')
            ->where('user_scopes.user_id', $user->getKey())
            ->max('confidentiality_levels.rank');
    }

    /** Ex. type CTR, année 2026, numéro 97 → DCS-CTR-2026-000097. */
    public static function referenceFor(string $typeCode, int $year, int $number): string
    {
        return sprintf('DCS-%s-%d-%06d', $typeCode, $year, $number);
    }
}
