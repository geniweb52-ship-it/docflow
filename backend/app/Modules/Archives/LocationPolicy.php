<?php

namespace App\Modules\Archives;

use App\Modules\Identity\Models\User;

class LocationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('location.view');
    }

    public function create(User $user): bool
    {
        return $user->can('location.manage');
    }

    public function update(User $user): bool
    {
        return $user->can('location.manage');
    }
}
