<?php

namespace App\Support\Http;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Traduit les exceptions en réponses RFC 9457. Un 403 et un 404 ont le même message :
 * l'API ne révèle pas l'existence d'un objet hors périmètre (CDC §4.4 règle 6).
 */
final class ProblemRenderer
{
    public static function render(Throwable $e): ?JsonResponse
    {
        return match (true) {
            $e instanceof ValidationException => Problem::invalid(
                array_map('array_values', $e->errors()),
            ),
            $e instanceof AuthenticationException => Problem::response(401, 'Non authentifié', 'Votre session a expiré. Reconnectez-vous.'),
            $e instanceof AuthorizationException, $e instanceof AccessDeniedHttpException => Problem::response(403, 'Accès non autorisé', 'Accès non autorisé.'),
            $e instanceof ModelNotFoundException, $e instanceof NotFoundHttpException => Problem::response(404, 'Introuvable', 'Accès non autorisé.'),
            $e instanceof TokenMismatchException => Problem::response(419, 'Jeton CSRF expiré', 'Votre session a expiré. Rechargez la page.'),
            $e instanceof ThrottleRequestsException => self::throttled($e),
            $e instanceof HttpExceptionInterface => Problem::response($e->getStatusCode(), self::title($e->getStatusCode()), $e->getStatusCode() < 500 ? ($e->getMessage() ?: null) : null),
            // Erreur inattendue : aucun détail technique renvoyé (journalisée par Laravel)
            default => config('app.debug') ? null : Problem::response(500, 'Erreur interne', 'Une erreur inattendue est survenue.'),
        };
    }

    private static function throttled(ThrottleRequestsException $e): JsonResponse
    {
        $response = Problem::response(429, 'Trop de requêtes', 'Trop de tentatives. Réessayez dans une minute.');
        foreach ($e->getHeaders() as $name => $value) {
            $response->headers->set($name, (string) $value);
        }

        return $response;
    }

    private static function title(int $status): string
    {
        return match ($status) {
            405 => 'Méthode non autorisée',
            409 => 'Conflit',
            413 => 'Contenu trop volumineux',
            503 => 'Service indisponible',
            default => 'Erreur',
        };
    }
}
