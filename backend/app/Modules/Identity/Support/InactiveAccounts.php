<?php

namespace App\Modules\Identity\Support;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Comptes inactifs (CDC §9.1, revue périodique des comptes) : comptes actifs sans connexion depuis
 * `docflow.security.inactive_days` jours. Un compte jamais utilisé compte depuis sa création.
 */
final class InactiveAccounts
{
    public static function days(): int
    {
        return max(1, (int) config('docflow.security.inactive_days'));
    }

    public static function cutoff(): Carbon
    {
        return Carbon::now()->subDays(self::days());
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public static function scope(Builder $query): Builder
    {
        return $query->where('status', User::STATUS_ACTIVE)
            ->whereRaw('coalesce(last_login_at, created_at) < ?', [self::cutoff()]);
    }

    public static function count(): int
    {
        return self::scope(User::query())->count();
    }

    public static function isInactive(User $user): bool
    {
        $last = $user->last_login_at ?? $user->created_at;

        return $user->isActive() && $last !== null && $last->lt(self::cutoff());
    }
}
