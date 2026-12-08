<?php

namespace App\Modules\Audit\Services;

use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Service unique d'écriture du journal d'audit (CDC §6.4).
 *
 * - Appelé dans la même transaction que l'action : si l'action échoue, l'évènement n'est pas écrit.
 * - Chaque ligne contient l'empreinte de la précédente ; `audit:verify` détecte toute altération.
 * - Ne reçoit jamais de mot de passe, jeton, secret ni contenu de document : les clés sensibles
 *   du contexte sont retirées par sécurité.
 */
class AuditLogger
{
    public const GENESIS = '0000000000000000000000000000000000000000000000000000000000000000';

    /** Clés jamais journalisées, même si un appelant les transmet par erreur. */
    private const FORBIDDEN_KEYS = ['password', 'current', 'password_confirmation', 'token', 'secret', 'mfa_secret', 'code', 'content'];

    /** Verrou applicatif qui sérialise l'écriture de la chaîne (deux écritures simultanées ne peuvent pas partager le même prev_hash). */
    private const LOCK_KEY = 4_242_026;

    public function __construct(private readonly Request $request) {}

    /**
     * @param  array<string, scalar|null>  $context
     * @param  bool  $system  traitement automatique (antivirus…) : jamais attribué à l'utilisateur de la requête
     */
    public function record(
        string $action,
        Model|string|null $object = null,
        string $result = AuditEvent::RESULT_SUCCESS,
        array $context = [],
        ?User $actor = null,
        ?string $actorLabel = null,
        ?string $objectReference = null,
        bool $system = false,
    ): AuditEvent {
        if (! $system) {
            $actor ??= $this->request->user() instanceof User ? $this->request->user() : null;
        }

        [$objectType, $objectId, $reference] = $this->describe($object, $objectReference);

        return DB::transaction(function () use ($action, $result, $context, $actor, $actorLabel, $objectType, $objectId, $reference) {
            // Revu (CDC §6.5) : fonction PostgreSQL sans donnée utilisateur, paramètre lié.
            DB::select('select pg_advisory_xact_lock(?)', [self::LOCK_KEY]);

            $prev = AuditEvent::query()->orderByDesc('seq')->value('hash') ?? self::GENESIS;

            $event = new AuditEvent;
            $event->forceFill([
                'id' => (string) Str::uuid7(),
                'actor_id' => $actor?->getKey(),
                'actor_label' => $actor !== null ? $actor->username : ($actorLabel ?? 'systeme'),
                'action' => $action,
                'object_type' => $objectType,
                'object_id' => $objectId,
                'object_reference' => $reference,
                'result' => $result,
                'ip' => $this->request->ip(),
                'user_agent' => Str::limit((string) $this->request->userAgent(), 250, ''),
                'context' => $this->clean($context),
                'occurred_at' => Carbon::now()->utc()->startOfSecond(),
                'prev_hash' => $prev,
            ]);
            $event->forceFill(['hash' => self::hash($event)]);
            $event->save();

            return $event;
        });
    }

    /**
     * Empreinte d'une ligne : SHA-256 de la précédente et des champs métier, sérialisés de façon stable.
     */
    public static function hash(AuditEvent $e): string
    {
        $context = $e->context ?? [];
        ksort($context);

        $payload = json_encode([
            $e->prev_hash,
            $e->id,
            $e->actor_id,
            $e->actor_label,
            $e->action,
            $e->object_type,
            $e->object_id,
            $e->object_reference,
            $e->result,
            $e->ip,
            $e->user_agent,
            $context,
            $e->occurred_at->utc()->format('Y-m-d\TH:i:s\Z'),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return hash('sha256', $payload);
    }

    /**
     * @return array{0: string|null, 1: string|null, 2: string|null}
     */
    private function describe(Model|string|null $object, ?string $reference): array
    {
        if ($object instanceof Model) {
            $attributes = $object->getAttributes();
            $ref = $reference
                ?? $attributes['reference']
                ?? $attributes['username']
                ?? $attributes['code']
                ?? null;

            return [Str::snake(class_basename($object)), (string) $object->getKey(), $ref !== null ? (string) $ref : null];
        }

        return [$object, null, $reference];
    }

    /**
     * @param  array<string, scalar|null>  $context
     * @return array<string, string>
     */
    private function clean(array $context): array
    {
        $out = [];
        foreach ($context as $key => $value) {
            if (in_array(strtolower((string) $key), self::FORBIDDEN_KEYS, true)) {
                continue;
            }
            $out[(string) $key] = Str::limit((string) $value, 500, '…');
        }

        return $out;
    }
}
