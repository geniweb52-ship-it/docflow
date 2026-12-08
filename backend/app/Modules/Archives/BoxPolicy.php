<?php

namespace App\Modules\Archives;

use App\Modules\Archives\Models\Box;
use App\Modules\Identity\Models\User;

/** Permission du rôle ET périmètre (service, confidentialité) : les deux sont exigés (CDC §6.2). */
class BoxPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('box.view');
    }

    public function view(User $user, Box $box): bool
    {
        return $user->can('box.view') && $box->isVisibleTo($user);
    }

    public function create(User $user): bool
    {
        return $user->can('box.create');
    }

    public function update(User $user, Box $box): bool
    {
        return $user->can('box.update') && $box->isVisibleTo($user);
    }
}
