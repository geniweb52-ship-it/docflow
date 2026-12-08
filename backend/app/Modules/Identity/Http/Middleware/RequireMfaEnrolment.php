<?php

namespace App\Modules\Identity\Http\Middleware;

use App\Modules\Identity\Models\User;
use App\Support\Http\Problem;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * MFA obligatoire pour certains rôles (CDC §6.1) : tant qu'elle n'est pas activée,
 * seuls le profil, l'activation de la MFA et la déconnexion restent accessibles.
 */
class RequireMfaEnrolment
{
    public const TYPE = 'https://docflow.dcs.sn/problems/mfa-enrolment-required';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user instanceof User && $user->mfaRequired() && ! $user->hasMfa()) {
            return Problem::response(403, 'Vérification en deux étapes requise', 'Votre rôle impose la vérification en deux étapes. Activez-la depuis votre profil.', type: self::TYPE);
        }

        return $next($request);
    }
}
