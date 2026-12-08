<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Identity\Http\Requests\LoginRequest;
use App\Modules\Identity\Http\Requests\MfaRequest;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\LoginAnomalies;
use App\Modules\Identity\Services\LoginService;
use App\Modules\Identity\Services\TotpService;
use App\Support\Http\Problem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Throwable;

/**
 * Connexion en deux temps (CDC §5.3, §6.1) :
 * POST /auth/login → { mfa_required } ; si MFA, POST /auth/mfa { code } ouvre la session.
 * Entre les deux, seul l'identifiant de l'utilisateur en attente est gardé en session (5 minutes, 5 essais).
 */
class AuthController extends Controller
{
    public const PENDING_KEY = 'auth.mfa_pending';

    public const STARTED_AT_KEY = 'auth.started_at';

    private const PENDING_TTL_SECONDS = 300;

    private const MAX_MFA_ATTEMPTS = 5;

    public function __construct(
        private readonly LoginService $logins,
        private readonly TotpService $totp,
        private readonly AuditLogger $audit,
        private readonly LoginAnomalies $anomalies,
    ) {}

    public function login(LoginRequest $request): JsonResponse
    {
        $result = $this->logins->attempt($request->string('username')->toString(), $request->string('password')->toString());

        if ($result['status'] === 'locked') {
            return $this->tooManyAttempts((int) $result['retry_after']);
        }
        if ($result['status'] === 'invalid' || $result['user'] === null) {
            return Problem::response(422, 'Identifiants invalides', 'Identifiant ou mot de passe incorrect.');
        }

        $user = $result['user'];
        $request->session()->regenerate();

        if ($user->hasMfa()) {
            $request->session()->put(self::PENDING_KEY, [
                'user_id' => $user->getKey(),
                'expires_at' => Carbon::now()->addSeconds(self::PENDING_TTL_SECONDS)->getTimestamp(),
                'attempts' => 0,
            ]);

            return response()->json(['mfa_required' => true]);
        }

        // Rôle soumis à la MFA mais pas encore activée : session ouverte, limitée au profil (middleware mfa.enrolled)
        $this->open($request, $user, ['mfa' => $user->mfaRequired() ? 'a_activer' : 'non']);

        return response()->json(['mfa_required' => false]);
    }

    public function mfa(MfaRequest $request): JsonResponse|Response
    {
        /** @var array{user_id: string, expires_at: int, attempts: int}|null $pending */
        $pending = $request->session()->get(self::PENDING_KEY);
        $user = $pending && $pending['expires_at'] > Carbon::now()->getTimestamp()
            ? User::query()->find($pending['user_id'])
            : null;

        if ($user === null || ! $user->isActive()) {
            $request->session()->forget(self::PENDING_KEY);

            return $this->invalidCode();
        }
        if ($user->locked_until !== null && $user->locked_until->isFuture()) {
            $request->session()->forget(self::PENDING_KEY);

            return $this->tooManyAttempts((int) ceil(Carbon::now()->diffInSeconds($user->locked_until, true)));
        }

        if (! $this->totp->verifyUser($user, $request->string('code')->toString())) {
            $this->logins->registerFailure($user, 'auth.mfa_failed');
            $pending['attempts']++;
            $pending['attempts'] >= self::MAX_MFA_ATTEMPTS
                ? $request->session()->forget(self::PENDING_KEY)
                : $request->session()->put(self::PENDING_KEY, $pending);

            return $this->invalidCode();
        }

        $request->session()->forget(self::PENDING_KEY);
        $request->session()->regenerate();
        $this->open($request, $user, ['mfa' => 'TOTP']);

        return response()->noContent();
    }

    public function logout(Request $request): Response
    {
        $this->audit->record('auth.logout', 'session');
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }

    /**
     * @param  array<string, string>  $context
     */
    private function open(Request $request, User $user, array $context): void
    {
        Auth::guard('web')->login($user);
        $request->session()->put(self::STARTED_AT_KEY, Carbon::now()->getTimestamp());
        $this->logins->registerSuccess($user);
        $this->audit->record('auth.login', 'session', context: $context, actor: $user);
        // La détection des connexions anormales ne doit jamais empêcher une connexion valide : l'erreur est consignée
        try {
            $this->anomalies->recordSuccess($user, $request);
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function invalidCode(): JsonResponse
    {
        return Problem::invalid(['code' => ['Code invalide ou expiré.']], 'Code invalide ou expiré.');
    }

    private function tooManyAttempts(int $seconds): JsonResponse
    {
        $minutes = max(1, (int) ceil($seconds / 60));
        $response = Problem::response(429, 'Trop de tentatives', "Trop de tentatives. Réessayez dans {$minutes} minute".($minutes > 1 ? 's' : '').'.');
        $response->headers->set('Retry-After', (string) $seconds);

        return $response;
    }
}
