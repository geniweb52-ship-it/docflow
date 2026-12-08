<?php

namespace App\Modules\Identity\Services;

use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Throwable;

/**
 * Vérification des identifiants (CDC §6.1) :
 * - message identique pour un identifiant inconnu, un mot de passe faux ou un compte inactif ;
 * - verrouillage progressif après 5 échecs consécutifs (1, 2, 4… minutes, 60 au plus) ;
 * - le temps de réponse ne révèle pas si l'identifiant existe (hachage factice).
 */
class LoginService
{
    public const MAX_ATTEMPTS = 5;

    public const MAX_LOCK_MINUTES = 60;

    public function __construct(private readonly AuditLogger $audit, private readonly LoginAnomalies $anomalies) {}

    /**
     * @return array{status: 'ok'|'invalid'|'locked', user: User|null, retry_after: int|null}
     */
    public function attempt(string $username, string $password): array
    {
        $username = mb_strtolower(trim($username));
        $user = User::query()->where('username', $username)->first();

        if ($user === null || $user->password === null) {
            // Même coût qu'une vraie vérification : pas d'énumération des comptes par le temps de réponse
            Hash::check($password, self::dummyHash());
            $this->audit->record('auth.login_failed', 'session', AuditEvent::RESULT_FAILURE, actorLabel: $username !== '' ? mb_substr($username, 0, 60) : 'inconnu');

            return ['status' => 'invalid', 'user' => null, 'retry_after' => null];
        }

        if ($user->locked_until !== null && $user->locked_until->isFuture()) {
            Hash::check($password, self::dummyHash());

            return ['status' => 'locked', 'user' => null, 'retry_after' => (int) ceil(Carbon::now()->diffInSeconds($user->locked_until, true))];
        }

        if (! Hash::check($password, $user->password) || ! $user->isActive()) {
            $this->registerFailure($user);

            return ['status' => 'invalid', 'user' => null, 'retry_after' => null];
        }

        if (Hash::needsRehash($user->password)) {
            $user->forceFill(['password' => $password]);
        }
        $user->forceFill(['failed_logins' => 0, 'locked_until' => null])->save();

        return ['status' => 'ok', 'user' => $user, 'retry_after' => null];
    }

    /** Échec du second facteur : compte dans le même verrouillage que le mot de passe. */
    public function registerFailure(User $user, string $action = 'auth.login_failed'): void
    {
        $failures = $user->failed_logins + 1;
        $lockedUntil = null;
        if ($failures >= self::MAX_ATTEMPTS) {
            $minutes = min(self::MAX_LOCK_MINUTES, 2 ** ($failures - self::MAX_ATTEMPTS));
            $lockedUntil = Carbon::now()->addMinutes($minutes);
        }
        $user->forceFill(['failed_logins' => $failures, 'locked_until' => $lockedUntil])->save();

        $this->audit->record($action, $user, AuditEvent::RESULT_FAILURE, ['echecs' => (string) $failures], actor: $user);
        if ($lockedUntil !== null) {
            $this->audit->record('auth.locked', $user, AuditEvent::RESULT_DENIED, ['jusqu_a' => $lockedUntil->copy()->utc()->toIso8601ZuluString()], actor: $user);
            try {
                $this->anomalies->recordLock($user, $failures, $lockedUntil);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    public function registerSuccess(User $user): void
    {
        $user->forceFill(['failed_logins' => 0, 'locked_until' => null, 'last_login_at' => Carbon::now()])->save();
    }

    private static function dummyHash(): string
    {
        static $hash = null;

        return $hash ??= Hash::make('docflow-dummy-password');
    }
}
