<?php

namespace App\Http\Middleware;

use App\Support\Http\Problem;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuse un corps JSON illisible (400) au lieu de le traiter comme une requête vide :
 * sinon une modification pourrait passer pour « aucun changement » sans que personne ne le voie.
 */
class RejectMalformedJson
{
    public function handle(Request $request, Closure $next): Response
    {
        $content = $request->getContent();
        if ($request->isJson() && $content !== '') {
            json_decode($content);
            if (json_last_error() !== JSON_ERROR_NONE) {
                return Problem::response(400, 'Requête invalide', 'Le corps de la requête n’est pas un JSON UTF-8 valide.');
            }
        }

        return $next($request);
    }
}
