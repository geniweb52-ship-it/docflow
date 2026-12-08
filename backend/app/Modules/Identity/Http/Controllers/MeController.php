<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Identity\Http\Requests\ChangePasswordRequest;
use App\Modules\Identity\Http\Requests\MfaRequest;
use App\Modules\Identity\Http\Resources\MeResource;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\SessionRegistry;
use App\Modules\Identity\Services\TotpService;
use App\Support\Http\Problem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Profil de l'utilisateur connecté : identité, permissions, périmètres, sessions, MFA, mot de passe.
 */
class MeController extends Controller
{
    private const SETUP_KEY = 'auth.mfa_setup_secret';

    public function __construct(private readonly AuditLogger $audit) {}

    public function show(Request $request): MeResource
    {
        return new MeResource($this->user($request)->load(['service', 'scopes.service', 'scopes.level', 'roles']));
    }

    public function sessions(Request $request, SessionRegistry $sessions): JsonResponse
    {
        return response()->json(['data' => $sessions->list($this->user($request), $request)]);
    }

    public function revokeSession(Request $request, string $session, SessionRegistry $sessions): JsonResponse|Response
    {
        if (! $sessions->revoke($this->user($request), $session, $request)) {
            return Problem::response(409, 'Action impossible', 'Impossible de fermer la session courante ici.');
        }
        $this->audit->record('auth.session_revoke', 'session');

        return response()->noContent();
    }

    /** Prépare l'activation de la MFA : le secret reste en session tant qu'un code n'a pas été confirmé. */
    public function mfaSetup(Request $request, TotpService $totp): JsonResponse
    {
        $secret = $totp->generateSecret();
        $request->session()->put(self::SETUP_KEY, $secret);

        $url = $totp->otpauthUrl($this->user($request), $secret);

        return response()->json(['data' => ['secret' => $secret, 'otpauth_url' => $url, 'qr_svg' => $totp->qrSvg($url)]]);
    }

    public function mfaConfirm(MfaRequest $request, TotpService $totp): JsonResponse|Response
    {
        $secret = $request->session()->get(self::SETUP_KEY);
        if (! is_string($secret) || ! $totp->verifySecret($secret, $request->string('code')->toString())) {
            return Problem::invalid(['code' => ['Code invalide ou expiré.']], 'Code invalide ou expiré.');
        }

        $user = $this->user($request);
        DB::transaction(function () use ($user, $secret) {
            $user->forceFill(['mfa_secret' => $secret, 'mfa_confirmed_at' => Carbon::now(), 'mfa_last_timestep' => null])->save();
            $this->audit->record('auth.mfa_enable', $user);
        });
        $request->session()->forget(self::SETUP_KEY);

        return response()->noContent();
    }

    /** Changement de mot de passe : les autres sessions sont fermées. */
    public function password(ChangePasswordRequest $request): Response
    {
        $user = $this->user($request);
        DB::transaction(function () use ($user, $request) {
            $user->forceFill(['password' => $request->string('password')->toString(), 'password_changed_at' => Carbon::now()])->save();
            DB::table('sessions')->where('user_id', $user->getKey())->where('id', '!=', $request->session()->getId())->delete();
            $this->audit->record('auth.password', $user);
        });

        return response()->noContent();
    }

    /** Préférences : notifications par courriel (CDC technique §5.1). La cloche reste toujours active. */
    public function preferences(Request $request): MeResource
    {
        $user = $this->user($request);
        $data = $request->validate(['email_notifications' => ['required', 'boolean']]);
        if ($user->email_notifications !== (bool) $data['email_notifications']) {
            $user->forceFill(['email_notifications' => (bool) $data['email_notifications']])->save();
            $this->audit->record('auth.preferences', $user, context: ['courriels' => $data['email_notifications'] ? 'activés' : 'coupés']);
        }

        return $this->show($request);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
