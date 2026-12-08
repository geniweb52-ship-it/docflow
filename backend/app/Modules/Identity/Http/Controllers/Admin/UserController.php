<?php

namespace App\Modules\Identity\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Classification\Models\ConfidentialityLevel;
use App\Modules\Identity\Http\Requests\StoreUserRequest;
use App\Modules\Identity\Http\Requests\UpdateUserRequest;
use App\Modules\Identity\Http\Requests\UserActionRequest;
use App\Modules\Identity\Http\Resources\AdminUserResource;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\Invitations;
use App\Modules\Identity\Services\SessionRegistry;
use App\Modules\Identity\Support\AccessCatalog;
use App\Modules\Identity\Support\InactiveAccounts;
use App\Modules\Organization\Models\Service;
use App\Support\Http\ListQuery;
use App\Support\Http\Problem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Administration des comptes (CDC §5.3 /admin/users). Toute modification de droits exige un motif
 * et est journalisée ; la suspension révoque immédiatement les sessions.
 */
class UserController extends Controller
{
    private const WITH = ['service', 'roles', 'scopes.level'];

    public function __construct(private readonly AuditLogger $audit, private readonly Invitations $invitations) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', User::class);
        $request->validate([
            'status' => ['nullable', 'in:actif,suspendu,invite'],
            'role' => ['nullable', 'string', 'max:40'],
            'inactive' => ['nullable', 'boolean'],
        ]);

        $query = User::query()->with(self::WITH)
            ->when($request->boolean('inactive'), fn (Builder $q) => InactiveAccounts::scope($q))
            ->when($request->query('status'), fn (Builder $q, $v) => $q->where('status', $v))
            ->when($request->query('role'), fn (Builder $q, $v) => $q->role((string) $v));

        return response()->json(ListQuery::paginate(
            $request,
            $query,
            AdminUserResource::class,
            sorts: [
                'name' => 'name',
                'last_login_at' => 'last_login_at',
                'service' => fn (Builder $q, string $dir) => $q->orderBy(
                    Service::query()->select('name')->whereColumn('services.id', 'users.service_id'),
                    $dir,
                ),
            ],
            searchable: ['name', 'username', 'email'],
            defaultSort: 'name',
        ));
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $this->authorize('create', User::class);
        $data = $request->validated();

        $user = DB::transaction(function () use ($data) {
            $user = new User([
                'name' => $data['name'],
                'username' => $data['username'],
                'email' => $data['email'],
                'service_id' => $data['service_id'],
                'title' => AccessCatalog::ROLES[$data['roles'][0]]['label'],
                'status' => User::STATUS_INVITED,
            ]);
            $user->save();
            $user->syncRoles($data['roles']);
            $this->syncScope($user, $data['service_id'], $data['max_confidentiality']);
            $this->audit->record('user.create', $user, context: ['roles' => implode(', ', $data['roles']), 'confidentialite' => $data['max_confidentiality']]);

            return $user;
        });

        return (new AdminUserResource($user->load(self::WITH)))
            ->additional(['meta' => ['invitation_sent' => $this->sendInvitation($user)]])
            ->response()->setStatusCode(201);
    }

    /** Renvoie le courriel d'invitation d'un compte qui n'a pas encore choisi son mot de passe ; l'ancien lien est annulé. */
    public function invite(User $user): JsonResponse
    {
        $this->authorize('update', $user);
        if ($user->status !== User::STATUS_INVITED) {
            return Problem::response(409, 'Compte déjà activé', 'Ce compte a déjà choisi son mot de passe.');
        }
        if (! $this->sendInvitation($user)) {
            return Problem::response(502, 'Envoi impossible', 'Le courriel n’a pas pu être envoyé. Vérifiez la configuration de la messagerie.');
        }

        return (new AdminUserResource($user->load(self::WITH)))->additional(['meta' => ['invitation_sent' => true]])->response();
    }

    private function sendInvitation(User $user): bool
    {
        $sent = $this->invitations->send($user);
        $this->audit->record('user.invite', $user, $sent ? AuditEvent::RESULT_SUCCESS : AuditEvent::RESULT_FAILURE, context: ['destinataire' => $user->email]);

        return $sent;
    }

    public function update(UpdateUserRequest $request, User $user): JsonResponse
    {
        $this->authorize('update', $user);
        $data = $request->validated();
        $user->load(self::WITH);

        $currentRoles = $user->getRoleNames()->sort()->values()->all();
        $newRoles = null;
        if (isset($data['roles'])) {
            /** Rôles validés par UpdateUserRequest (chaînes du catalogue). */
            $newRoles = array_map('strval', (array) $data['roles']);
            sort($newRoles);
        }
        $rolesChanged = $newRoles !== null && $newRoles !== $currentRoles;
        $levelChanged = isset($data['max_confidentiality']) && $data['max_confidentiality'] !== $user->maxConfidentiality();
        $serviceChanged = isset($data['service_id']) && $data['service_id'] !== $user->service_id;
        $rightsChanged = $rolesChanged || $levelChanged || $serviceChanged;

        if ($rightsChanged && mb_strlen(trim((string) ($data['reason'] ?? ''))) < 5) {
            return Problem::invalid(['reason' => ['Un motif est obligatoire pour tout changement de droits.']]);
        }
        if ($rightsChanged && $user->is($request->user())) {
            return Problem::response(409, 'Action impossible', 'Vous ne pouvez pas modifier vos propres droits.');
        }

        DB::transaction(function () use ($user, $data, $rolesChanged, $levelChanged, $serviceChanged, $rightsChanged) {
            $user->fill(array_intersect_key($data, array_flip(['name', 'email', 'service_id'])));
            $user->save();
            if ($rolesChanged) {
                $user->syncRoles($data['roles']);
            }
            if ($levelChanged || $serviceChanged) {
                $this->syncScope($user, $user->service_id, $data['max_confidentiality'] ?? (string) $user->maxConfidentiality());
            }
            $user->load(self::WITH);
            $this->audit->record(
                $rightsChanged ? 'user.rights' : 'user.update',
                $user,
                context: $rightsChanged
                    ? ['motif' => trim((string) $data['reason']), 'roles' => $user->getRoleNames()->implode(', '), 'confidentialite' => (string) $user->maxConfidentiality(), 'service' => $user->service->name]
                    : [],
            );
        });

        return (new AdminUserResource($user->load(self::WITH)))->response();
    }

    /** suspend | reactivate | reset-mfa, avec motif obligatoire. */
    public function action(UserActionRequest $request, User $user, string $action, SessionRegistry $sessions): JsonResponse
    {
        $this->authorize('update', $user);
        if ($user->is($request->user())) {
            return Problem::response(409, 'Action impossible', 'Vous ne pouvez pas modifier votre propre compte ici.');
        }

        DB::transaction(function () use ($user, $action, $request, $sessions) {
            if ($action === 'suspend') {
                $user->forceFill(['status' => User::STATUS_SUSPENDED])->save();
                $sessions->revokeAll($user);
            } elseif ($action === 'reactivate') {
                $user->forceFill(['status' => User::STATUS_ACTIVE, 'failed_logins' => 0, 'locked_until' => null])->save();
            } else {
                $user->forceFill(['mfa_secret' => null, 'mfa_confirmed_at' => null, 'mfa_last_timestep' => null])->save();
            }
            $this->audit->record("user.{$action}", $user, context: ['motif' => trim($request->string('reason')->toString())]);
        });

        return (new AdminUserResource($user->load(self::WITH)))->response();
    }

    /** Périmètre principal : le service de l'utilisateur et son niveau maximal (périmètres multiples : sprint 2). */
    private function syncScope(User $user, string $serviceId, string $levelCode): void
    {
        $levelId = ConfidentialityLevel::query()->where('code', $levelCode)->value('id');
        $user->scopes()->delete();
        $user->scopes()->create(['service_id' => $serviceId, 'confidentiality_level_id' => $levelId]);
    }
}
