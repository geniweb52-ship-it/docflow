<?php

namespace App\Modules\Identity\Services;

use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Notifications\AccountLocked;
use App\Modules\Identity\Notifications\UnusualLogin;
use App\Modules\Notification\Support\Recipients;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Détection des connexions anormales (CDC §9.1).
 * - Connexion réussie depuis un navigateur et un réseau inconnus (ou pas revus depuis `new_device_days`) :
 *   journalisée (`auth.new_device`) et signalée à la personne, qui peut fermer la session depuis son profil.
 *   La toute première connexion d'un compte ne déclenche rien : il n'y a pas encore d'appareil de référence.
 * - Compte verrouillé après des échecs répétés : signalé aux administrateurs (une fois par série d'échecs).
 */
class LoginAnomalies
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function recordSuccess(User $user, Request $request): void
    {
        $device = SessionRegistry::device((string) $request->userAgent());
        $network = self::network((string) $request->ip());
        $fingerprint = hash('sha256', $device.'|'.$network);
        $now = Carbon::now();
        $window = $now->copy()->subDays(max(1, (int) config('docflow.security.new_device_days')));

        $known = DB::table('login_devices')->where('user_id', $user->id)->get(['fingerprint', 'last_seen_at']);
        $match = $known->firstWhere('fingerprint', $fingerprint);
        $unusual = $known->isNotEmpty() && ($match === null || Carbon::parse($match->last_seen_at)->lt($window));

        if ($match === null) {
            DB::table('login_devices')->insert([
                'id' => (string) Str::uuid7(), 'user_id' => $user->id, 'fingerprint' => $fingerprint,
                'device' => $device, 'network' => $network, 'first_seen_at' => $now, 'last_seen_at' => $now,
            ]);
        } else {
            DB::table('login_devices')->where('user_id', $user->id)->where('fingerprint', $fingerprint)->update(['last_seen_at' => $now]);
        }

        if ($unusual) {
            $this->audit->record('auth.new_device', $user, AuditEvent::RESULT_SUCCESS, ['appareil' => $device, 'reseau' => $network], actor: $user);
            $user->notify(new UnusualLogin($device, $network, $now));
        }
    }

    public function recordLock(User $user, int $failures, Carbon $lockedUntil): void
    {
        // Une alerte par série : au premier verrouillage, pas à chaque prolongation
        if ($failures !== LoginService::MAX_ATTEMPTS) {
            return;
        }
        foreach (Recipients::withPermission('admin.access') as $admin) {
            $admin->notify(new AccountLocked($user->username, $failures, $lockedUntil));
        }
    }

    /** Réseau de l'adresse : /24 en IPv4, /48 en IPv6 (une adresse attribuée dynamiquement change souvent). */
    public static function network(string $ip): string
    {
        $packed = @inet_pton($ip);
        if ($packed === false) {
            return 'inconnu';
        }
        if (strlen($packed) === 4) {
            return inet_ntop(substr($packed, 0, 3)."\0").'/24';
        }

        return inet_ntop(substr($packed, 0, 6).str_repeat("\0", 10)).'/48';
    }
}
