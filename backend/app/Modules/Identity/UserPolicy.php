<?php

namespace App\Modules\Identity;

use App\Modules\Identity\Models\User;

/** Administration des comptes : réservée à la permission admin.access. */
class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('admin.access');
    }

    public function create(User $actor): bool
    {
        return $actor->can('admin.access');
    }

    public function update(User $actor, User $target): bool
    {
        return $actor->can('admin.access');
    }
}
