<?php

namespace App\Modules\Notification\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Notifications\DatabaseNotification;

/**
 * Notifications in-app de l'utilisateur connecté (cloche de la barre supérieure).
 * Chaque notification porte `title`, `body` et éventuellement `href` dans `data`.
 */
class NotificationController extends Controller
{
    private const LIMIT = 30;

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $items = $user->notifications()->limit(self::LIMIT)->get()
            ->map(fn (DatabaseNotification $n) => [
                'id' => $n->id,
                'title' => (string) ($n->data['title'] ?? ''),
                'body' => (string) ($n->data['body'] ?? ''),
                'href' => isset($n->data['href']) ? (string) $n->data['href'] : null,
                'read' => $n->read_at !== null,
                'created_at' => $n->created_at?->utc()->toIso8601ZuluString(),
            ]);

        return response()->json(['data' => $items->values()]);
    }

    /** Marque comme lues les notifications données, ou toutes si `ids` est absent. */
    public function read(Request $request): Response
    {
        $request->validate(['ids' => ['nullable', 'array', 'max:100'], 'ids.*' => ['uuid']]);

        /** @var User $user */
        $user = $request->user();

        $user->unreadNotifications()
            ->when($request->input('ids'), fn ($q, $ids) => $q->whereIn('id', $ids))
            ->update(['read_at' => now()]);

        return response()->noContent();
    }
}
