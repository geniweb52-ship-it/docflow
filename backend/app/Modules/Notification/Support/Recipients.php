<?php

namespace App\Modules\Notification\Support;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Collection;

/** Destinataires des notifications in-app : comptes actifs qui détiennent une permission. */
final class Recipients
{
    /** @return Collection<int, User> */
    public static function withPermission(string $permission): Collection
    {
        return User::permission($permission)->where('status', User::STATUS_ACTIVE)->get();
    }
}
