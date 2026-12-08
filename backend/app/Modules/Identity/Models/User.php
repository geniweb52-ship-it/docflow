<?php

namespace App\Modules\Identity\Models;

use App\Modules\Identity\Support\AccessCatalog;
use App\Modules\Organization\Models\Service;
use App\Support\Models\HasAuthors;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Spatie\Permission\Traits\HasRoles;

/**
 * Compte nominatif (CDC §5.2). Le secret MFA est chiffré en base (cast `encrypted`).
 *
 * @property string $id
 * @property string $username
 * @property string $name
 * @property string $email
 * @property bool $email_notifications
 * @property string $title
 * @property string $service_id
 * @property string $status
 * @property string|null $password
 * @property string|null $mfa_secret
 * @property Carbon|null $mfa_confirmed_at
 * @property int|null $mfa_last_timestep
 * @property Carbon|null $last_login_at
 * @property int $failed_logins
 * @property Carbon|null $locked_until
 * @property-read Service $service
 * @property-read Collection<int, UserScope> $scopes
 */
#[UseFactory(UserFactory::class)]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasAuthors, HasFactory, HasRoles, HasUuids, Notifiable, SoftDeletes;

    public const STATUS_ACTIVE = 'actif';

    public const STATUS_SUSPENDED = 'suspendu';

    public const STATUS_INVITED = 'invite';

    /** Garde utilisée par spatie/laravel-permission. */
    protected string $guard_name = 'web';

    protected $fillable = ['username', 'name', 'email', 'title', 'service_id', 'status'];

    protected $hidden = ['password', 'remember_token', 'mfa_secret', 'mfa_last_timestep'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'mfa_secret' => 'encrypted',
            'mfa_confirmed_at' => 'datetime',
            'mfa_last_timestep' => 'integer',
            'last_login_at' => 'datetime',
            'locked_until' => 'datetime',
            'failed_logins' => 'integer',
            'password_changed_at' => 'datetime',
            'email_notifications' => 'boolean',
        ];
    }

    /** @return BelongsTo<Service, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /** @return HasMany<UserScope, $this> */
    public function scopes(): HasMany
    {
        return $this->hasMany(UserScope::class);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function hasMfa(): bool
    {
        return $this->mfa_secret !== null && $this->mfa_confirmed_at !== null;
    }

    /** Vrai si l'un des rôles impose la MFA (CDC §6.1). */
    public function mfaRequired(): bool
    {
        return $this->getRoleNames()->contains(fn (string $r) => AccessCatalog::roleRequiresMfa($r));
    }

    /** Niveau de confidentialité maximal, tous périmètres confondus (affiché dans l'administration). */
    public function maxConfidentiality(): ?string
    {
        return $this->scopes->sortByDesc(fn (UserScope $s) => $s->level->rank)->first()?->level->code;
    }
}
