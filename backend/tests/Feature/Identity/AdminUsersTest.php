<?php

use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Identity\Models\User;
use App\Modules\Organization\Models\Service;
use Illuminate\Support\Facades\DB;

function admin(): User
{
    return makeUser(['admin_fonctionnel'], service: 'DIR', mfa: true);
}

it('réserve l’administration des comptes à admin.access', function (string $role) {
    $user = makeUser([$role], mfa: true);

    signIn($user)->getJson('/api/v1/admin/users')->assertForbidden()->assertJsonPath('detail', 'Accès non autorisé.');
    signIn($user)->postJson('/api/v1/admin/users', [])->assertForbidden();
    signIn($user)->getJson('/api/v1/admin/roles')->assertForbidden();
})->with(['agent', 'archiviste', 'responsable_archives', 'direction', 'auditeur']);

it('liste, filtre et pagine les comptes', function () {
    $admin = admin();
    makeUser(['agent'], attributes: ['name' => 'Fatou Sarr', 'username' => 'f.sarr']);
    makeUser(['archiviste'], attributes: ['name' => 'Ousmane Gueye', 'status' => User::STATUS_SUSPENDED]);

    signIn($admin)->getJson('/api/v1/admin/users?per_page=2&sort=name')
        ->assertOk()
        ->assertJsonPath('meta', ['page' => 1, 'per_page' => 2, 'total' => 3, 'last_page' => 2])
        ->assertJsonStructure(['data' => [['id', 'name', 'username', 'email', 'service' => ['id', 'name'], 'roles', 'max_confidentiality', 'status', 'mfa_enabled', 'mfa_required', 'last_login_at']]]);

    signIn($admin)->getJson('/api/v1/admin/users?q=SARR')->assertJsonCount(1, 'data')->assertJsonPath('data.0.username', 'f.sarr');
    signIn($admin)->getJson('/api/v1/admin/users?status=suspendu')->assertJsonCount(1, 'data');
    signIn($admin)->getJson('/api/v1/admin/users?role=archiviste')->assertJsonCount(1, 'data');
    signIn($admin)->getJson('/api/v1/admin/users?per_page=500')->assertJsonPath('meta.per_page', 100);
});

it('crée un compte invité, journalisé', function () {
    $payload = [
        'name' => 'Khady Ba', 'username' => 'K.Ba', 'email' => 'k.ba@dcs.example',
        'service_id' => Service::query()->where('code', 'CPT')->value('id'),
        'roles' => ['agent'], 'max_confidentiality' => 'confidentiel',
    ];

    signIn(admin())->postJson('/api/v1/admin/users', $payload)
        ->assertCreated()
        ->assertJsonPath('data.username', 'k.ba')
        ->assertJsonPath('data.status', 'invite')
        ->assertJsonPath('data.max_confidentiality', 'confidentiel');

    expect(AuditEvent::query()->where('action', 'user.create')->value('object_reference'))->toBe('k.ba');

    signIn(admin())->postJson('/api/v1/admin/users', [...$payload, 'roles' => ['super_admin']])
        ->assertStatus(422)
        ->assertJsonPath('errors.username.0', 'Cet identifiant est déjà utilisé.')
        ->assertJsonPath('errors.email.0', 'Cette adresse est déjà utilisée.')
        ->assertJson(['errors' => ['roles.0' => ['Valeur non autorisée.']]]);
});

it('exige un motif pour changer des droits et le journalise', function () {
    $admin = admin();
    $agent = makeUser(['agent'], level: 'interne');

    signIn($admin)->patchJson("/api/v1/admin/users/{$agent->id}", ['roles' => ['archiviste']])
        ->assertStatus(422)->assertJsonPath('errors.reason.0', 'Un motif est obligatoire pour tout changement de droits.');

    signIn($admin)->patchJson("/api/v1/admin/users/{$agent->id}", ['roles' => ['archiviste'], 'max_confidentiality' => 'confidentiel', 'reason' => 'Mutation aux Archives'])
        ->assertOk()
        ->assertJsonPath('data.roles', ['archiviste'])
        ->assertJsonPath('data.max_confidentiality', 'confidentiel');

    $event = AuditEvent::query()->where('action', 'user.rights')->sole();
    expect($event->context['motif'])->toBe('Mutation aux Archives')
        ->and($event->context['roles'])->toBe('archiviste');

    // Simple changement de nom : pas de motif requis
    signIn($admin)->patchJson("/api/v1/admin/users/{$agent->id}", ['name' => 'Nom Corrigé'])->assertOk();
});

it('n’accepte que les champs prévus (liste blanche)', function () {
    $agent = makeUser();
    signIn(admin())->patchJson("/api/v1/admin/users/{$agent->id}", ['name' => 'Nouveau Nom', 'status' => 'actif', 'password' => 'x', 'mfa_secret' => 'x'])->assertOk();

    $fresh = $agent->fresh();
    expect($fresh->name)->toBe('Nouveau Nom')->and($fresh->mfa_secret)->toBeNull();
});

it('suspend un compte en révoquant ses sessions, puis le réactive', function () {
    $admin = admin();
    $agent = makeUser();
    DB::table('sessions')->insert(['id' => 'session-agent', 'user_id' => $agent->id, 'ip_address' => '10.0.0.2', 'user_agent' => 'Chrome', 'payload' => '', 'last_activity' => now()->getTimestamp()]);

    signIn($admin)->postJson("/api/v1/admin/users/{$agent->id}/suspend", ['reason' => 'abc'])->assertStatus(422);
    signIn($admin)->postJson("/api/v1/admin/users/{$agent->id}/suspend", ['reason' => 'Départ de DCS'])
        ->assertOk()->assertJsonPath('data.status', 'suspendu');
    expect(DB::table('sessions')->where('user_id', $agent->id)->count())->toBe(0);

    signIn($admin)->postJson("/api/v1/admin/users/{$agent->id}/reactivate", ['reason' => 'Retour de congé'])
        ->assertOk()->assertJsonPath('data.status', 'actif');
    expect(AuditEvent::query()->whereIn('action', ['user.suspend', 'user.reactivate'])->count())->toBe(2);
});

it('interdit d’agir sur son propre compte', function () {
    $admin = admin();
    signIn($admin)->postJson("/api/v1/admin/users/{$admin->id}/suspend", ['reason' => 'Test interdit'])->assertStatus(409);
    signIn($admin)->patchJson("/api/v1/admin/users/{$admin->id}", ['roles' => ['responsable_archives'], 'reason' => 'Je me promeus'])->assertStatus(409);
});

it('réinitialise la MFA d’un compte', function () {
    $target = makeUser(['responsable_archives'], mfa: true);
    signIn(admin())->postJson("/api/v1/admin/users/{$target->id}/reset-mfa", ['reason' => 'Téléphone perdu'])
        ->assertOk()->assertJsonPath('data.mfa_enabled', false);
});

it('ne révèle pas l’existence d’un compte inconnu', function () {
    signIn(admin())->patchJson('/api/v1/admin/users/01a24d15-0000-7000-8000-000000000000', ['name' => 'X Y Z'])
        ->assertNotFound()->assertJsonPath('detail', 'Accès non autorisé.');
});

it('liste les rôles avec leurs permissions', function () {
    signIn(admin())->getJson('/api/v1/admin/roles')
        ->assertOk()
        ->assertJsonCount(6, 'data')
        ->assertJsonFragment(['code' => 'auditeur', 'label' => 'Auditeur', 'mfa_required' => true]);
});
