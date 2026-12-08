<?php

namespace App\Modules\Audit;

use App\Modules\Identity\Models\User;

class AuditEventPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('audit.view');
    }
}
