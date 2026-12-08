<?php

namespace App\Modules\Identity\Http\Middleware;

use App\Modules\Identity\Http\Controllers\AuthController;
use App\Modules\Identity\Models\User;
use App\Support\Http\Problem;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Durée de vie d'une session (CDC §6.1) : 30 minutes d'inactivité (SESSION_LIFETIME) et 10 heures au plus
 * depuis la connexion. Un compte suspendu entre-temps est déconnecté à la requête suivante.
 */
class EnsureSessionIsValid
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return $next($request);
        }

        $startedAt = (int) $request->session()->get(AuthController::STARTED_AT_KEY, 0);
        $maxHours = (int) config('docflow.session_max_hours', 10);
        $expired = $startedAt === 0 || Carbon::createFromTimestamp($startedAt)->addHours($maxHours)->isPast();

        if ($expired || ! $user->isActive()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return Problem::response(401, 'Session expirée', 'Votre session a expiré. Reconnectez-vous.');
        }

        return $next($request);
    }
}
