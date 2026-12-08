<?php

namespace App\Modules\Archives\Models;

use App\Modules\Classification\Models\ConfidentialityLevel;
use App\Modules\Identity\Models\User;
use App\Modules\Organization\Models\Service;
use App\Modules\Retention\Models\RetentionRule;
use App\Support\Models\HasAuthors;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Boîte d'archives rangée sur une tablette (PHY-002). Sa référence est aussi le contenu de son QR code.
 *
 * @property string $id
 * @property string $reference
 * @property string $title
 * @property string $service_id
 * @property string $confidentiality_level_id
 * @property string|null $retention_rule_id
 * @property string $location_id
 * @property int $position
 * @property string $typology
 * @property string|null $classification
 * @property Carbon $date_from
 * @property Carbon $date_to
 * @property string $status
 * @property string $condition
 * @property string|null $linear_meters
 * @property string|null $owner_id
 * @property string|null $updated_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Service $service
 * @property-read ConfidentialityLevel $level
 * @property-read RetentionRule|null $retentionRule
 * @property-read Location $location
 * @property-read User|null $owner
 */
class Box extends Model
{
    use HasAuthors, HasUuids;

    /** États (PHY-008). « prete » et « eliminee » ne s'atteignent que par le cycle de prêt et le sort final. */
    public const STATUSES = ['disponible', 'en_consultation', 'prete', 'en_transfert', 'a_traiter', 'bloquee', 'eliminee'];

    public const STATUS_LABELS = [
        'disponible' => 'Disponible', 'en_consultation' => 'En consultation', 'prete' => 'Prêtée', 'en_transfert' => 'En transfert',
        'a_traiter' => 'À traiter', 'bloquee' => 'Bloquée', 'eliminee' => 'Éliminée',
    ];

    /**
     * Changements d'état manuels permis (PHY-008 : transitions contrôlées). Débloquer une boîte est réservé aux
     * valideurs (loan.approve), comme le blocage.
     *
     * @var array<string, list<string>>
     */
    public const MANUAL_TRANSITIONS = [
        'disponible' => ['en_consultation', 'en_transfert', 'a_traiter', 'bloquee'],
        'en_consultation' => ['disponible'],
        'en_transfert' => ['disponible', 'a_traiter'],
        'a_traiter' => ['disponible', 'bloquee'],
        'bloquee' => ['disponible', 'a_traiter'],
    ];

    public const STATUS_AVAILABLE = 'disponible';

    public const STATUS_DESTROYED = 'eliminee';

    protected $fillable = [
        'reference', 'title', 'service_id', 'confidentiality_level_id', 'retention_rule_id', 'location_id', 'position',
        'typology', 'classification', 'date_from', 'date_to', 'status', 'condition', 'owner_id', 'linear_meters',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['date_from' => 'date', 'date_to' => 'date', 'position' => 'integer', 'linear_meters' => 'decimal:2'];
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

    /** @return BelongsTo<RetentionRule, $this> */
    public function retentionRule(): BelongsTo
    {
        return $this->belongsTo(RetentionRule::class);
    }

    /** @return BelongsTo<Location, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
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

    /** @return HasMany<BoxIncident, $this> Fiches d'incident matériel (PHY-009). */
    public function incidents(): HasMany
    {
        return $this->hasMany(BoxIncident::class);
    }

    /** @return HasMany<Folder, $this> */
    public function folders(): HasMany
    {
        return $this->hasMany(Folder::class);
    }

    /**
     * Périmètre ABAC (CDC §6.2) : service de la boîte couvert par un périmètre de l'utilisateur,
     * avec un niveau de confidentialité au moins égal à celui de la boîte.
     *
     * @param  Builder<Box>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->whereExists(fn ($q) => $q->select(DB::raw(1))
            ->from('user_scopes')
            ->join('confidentiality_levels as scope_level', 'scope_level.id', '=', 'user_scopes.confidentiality_level_id')
            ->join('confidentiality_levels as box_level', 'box_level.id', '=', 'boxes.confidentiality_level_id')
            ->where('user_scopes.user_id', $user->getKey())
            ->whereColumn('user_scopes.service_id', 'boxes.service_id')
            ->whereColumn('box_level.rank', '<=', 'scope_level.rank'));
    }

    public function isVisibleTo(User $user): bool
    {
        return self::query()->whereKey($this->getKey())->visibleTo($user)->exists();
    }

    /** Ex. tablette A-R03-T2, numéro 117 → BOX-A03-T2-0117. */
    public static function referenceFor(Location $shelf, int $number): string
    {
        return sprintf('BOX-%s-%04d', str_replace('-R', '', $shelf->code), $number);
    }
}
