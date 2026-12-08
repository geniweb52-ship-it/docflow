<?php

namespace App\Modules\Identity\Http\Resources;

use App\Modules\Archives\Models\Loan;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Profil de l'utilisateur connecté (GET /me) : sert au frontend à construire les menus.
 *
 * @mixin User
 */
class MeResource extends JsonResource
{
    public static $wrap = null;

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'username' => $this->username,
            'email' => $this->email,
            'title' => $this->title,
            'service' => ['id' => $this->service->id, 'code' => $this->service->code, 'name' => $this->service->name],
            'roles' => $this->getRoleNames()->values(),
            'permissions' => $this->getAllPermissions()->pluck('name')->sort()->values(),
            'scopes' => $this->scopes->map(fn (UserScope $s) => [
                'service_id' => $s->service_id,
                'service_name' => $s->service->name,
                'max_confidentiality' => $s->level->code,
            ])->values(),
            'mfa_enabled' => $this->hasMfa(),
            'email_notifications' => (bool) $this->email_notifications,
            // L'envoi par courriel peut être coupé pour toute l'installation
            'email_notifications_available' => (bool) config('docflow.notifications.mail'),
            'mfa_required' => $this->mfaRequired(),
            'counters' => ['overdue_loans' => $this->can('loan.approve')
                ? Loan::query()->overdue()->whereHas('box', fn (Builder $q) => $q->visibleTo($this->resource))->count()
                : 0],
        ];
    }
}
