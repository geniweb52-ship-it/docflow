<?php

namespace App\Support\Http;

use Illuminate\Http\JsonResponse;

/**
 * Réponse d'erreur normalisée RFC 9457 (CDC §5.4) : type, title, status, detail, errors.
 * Le frontend lit `detail` pour le message global et `errors` champ par champ.
 */
final class Problem
{
    /**
     * @param  array<string, list<string>>  $errors
     */
    public static function response(int $status, string $title, ?string $detail = null, array $errors = [], ?string $type = null): JsonResponse
    {
        $body = [
            'type' => $type ?? 'about:blank',
            'title' => $title,
            'status' => $status,
        ];
        if ($detail !== null) {
            $body['detail'] = $detail;
        }
        if ($errors !== []) {
            $body['errors'] = $errors;
        }

        return new JsonResponse($body, $status, ['Content-Type' => 'application/problem+json']);
    }

    /**
     * Erreur de validation d'un ou plusieurs champs (422).
     *
     * @param  array<string, list<string>>  $errors
     */
    public static function invalid(array $errors, string $detail = 'Le formulaire contient des erreurs.'): JsonResponse
    {
        return self::response(422, 'Données invalides', $detail, $errors);
    }
}
