<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Identity\Http\Requests\AcceptInvitationRequest;
use App\Modules\Identity\Services\Invitations;
use App\Support\Http\Problem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Lien d'invitation (sans session) : POST /auth/invitation/check vérifie le lien et renvoie le nom
 * et l'identifiant ; POST /auth/invitation fixe le premier mot de passe et active le compte.
 */
class InvitationController extends Controller
{
    public function __construct(private readonly Invitations $invitations, private readonly AuditLogger $audit) {}

    public function check(AcceptInvitationRequest $request): JsonResponse
    {
        $user = $this->invitations->find($request->string('email')->toString(), $request->string('token')->toString());

        return $user === null
            ? $this->invalid()
            : response()->json(['data' => ['name' => $user->name, 'username' => $user->username, 'mfa_required' => $user->mfaRequired()]]);
    }

    public function accept(AcceptInvitationRequest $request): JsonResponse|Response
    {
        $user = $this->invitations->find($request->string('email')->toString(), $request->string('token')->toString());
        if ($user === null) {
            return $this->invalid();
        }

        $this->invitations->accept($user, $request->string('password')->toString());
        $this->audit->record('user.activate', $user, actor: $user);

        return response()->noContent();
    }

    private function invalid(): JsonResponse
    {
        return Problem::response(410, 'Invitation invalide', 'Ce lien d’invitation est invalide, expiré ou déjà utilisé. Demandez à un administrateur de vous en renvoyer un.');
    }
}
