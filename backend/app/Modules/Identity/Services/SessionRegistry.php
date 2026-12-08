<?php

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Sessions ouvertes d'un utilisateur (table `sessions` du pilote database).
 * L'identifiant de session n'est jamais exposé : l'API publie son empreinte SHA-256.
 */
class SessionRegistry
{
    /**
     * @return Collection<int, array{id: string, device: string, ip: string, last_active_at: string, current: bool}>
     */
    public function list(User $user, Request $request): Collection
    {
        $current = $request->hasSession() ? $request->session()->getId() : null;

        return DB::table('sessions')
            ->where('user_id', $user->getKey())
            ->orderByDesc('last_activity')
            ->get(['id', 'ip_address', 'user_agent', 'last_activity'])
            ->map(fn ($s) => [
                'id' => self::publicId((string) $s->id),
                'device' => self::device((string) $s->user_agent),
                'ip' => (string) $s->ip_address,
                'last_active_at' => Carbon::createFromTimestampUTC((int) $s->last_activity)->toIso8601ZuluString(),
                'current' => $s->id === $current,
            ])
            ->values();
    }

    /** Ferme une session de l'utilisateur. Renvoie false si elle n'existe pas ou si c'est la session courante. */
    public function revoke(User $user, string $publicId, Request $request): bool
    {
        $current = $request->session()->getId();
        $target = DB::table('sessions')->where('user_id', $user->getKey())->pluck('id')
            ->first(fn ($id) => hash_equals(self::publicId((string) $id), $publicId));

        if ($target === null || $target === $current) {
            return false;
        }

        return DB::table('sessions')->where('id', $target)->delete() > 0;
    }

    /** Révoque toutes les sessions (suspension de compte, CDC §6.1). */
    public function revokeAll(User $user): int
    {
        return DB::table('sessions')->where('user_id', $user->getKey())->delete();
    }

    public static function publicId(string $sessionId): string
    {
        return hash('sha256', $sessionId);
    }

    /** « Chrome · Windows » à partir de l'agent utilisateur ; volontairement simple. */
    public static function device(string $ua): string
    {
        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Chrome/') => 'Chrome',
            str_contains($ua, 'Safari/') => 'Safari',
            default => 'Navigateur',
        };
        $os = match (true) {
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'iPad') => 'iPadOS',
            str_contains($ua, 'iPhone') => 'iOS',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'Mac OS') => 'macOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => 'appareil inconnu',
        };

        return "{$browser} · {$os}";
    }
}
