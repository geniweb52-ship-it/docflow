<?php

namespace App\Modules\Identity\Http\Resources;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\InactiveAccounts;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class AdminUserResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'username' => $this->username,
            'email' => $this->email,
            'service' => ['id' => $this->service->id, 'name' => $this->service->name],
            'roles' => $this->getRoleNames()->values(),
            'max_confidentiality' => $this->maxConfidentiality(),
            'status' => $this->status,
            'mfa_enabled' => $this->hasMfa(),
            'mfa_required' => $this->mfaRequired(),
            'last_login_at' => $this->last_login_at?->copy()->utc()->toIso8601ZuluString(),
            'inactive' => InactiveAccounts::isInactive($this->resource),
        ];
    }
}
