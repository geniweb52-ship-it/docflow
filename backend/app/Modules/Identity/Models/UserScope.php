<?php

namespace App\Modules\Identity\Models;

use App\Modules\Classification\Models\ConfidentialityLevel;
use App\Modules\Organization\Models\Service;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Périmètre ABAC d'un utilisateur : un service et le niveau de confidentialité maximal
 * qu'il peut y consulter (CDC §5.2, §6.2).
 *
 * @property string $id
 * @property string $user_id
 * @property string $service_id
 * @property string $confidentiality_level_id
 * @property-read Service $service
 * @property-read ConfidentialityLevel $level
 */
class UserScope extends Model
{
    use HasUuids;

    protected $fillable = ['user_id', 'service_id', 'confidentiality_level_id'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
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
}
