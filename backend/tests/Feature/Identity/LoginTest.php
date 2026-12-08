<?php

use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Identity\Http\Controllers\AuthController;
use App\Modules\Identity\Http\Middleware\RequireMfaEnrolment;
use App\Modules\Identity\Models\User;
use Illuminate\Routing\Middleware\ThrottleRequests;

it('connecte un compte sans MFA et ouvre la session', function () {
    $user = makeUser(['agent']);

    $this->postJson('/api/v1/auth/login', ['username' => strtoupper($user->username), 'password' => TEST_PASSWORD])
        ->assertOk()
        ->assertExactJson(['mfa_required' => false]);

    $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('username', $user->username);
    expect($user->fresh()->last_login_at)->not->toBeNull()
        ->and(AuditEvent::query()->where('action', 'auth.login')->where('actor_id', $user->id)->exists())->toBeTrue();
});

it('renvoie le même message pour un identifiant inconnu, un mauvais mot de passe ou un compte suspendu', function () {
    $user = makeUser();
    $suspended = makeUser(attributes: ['status' => User::STATUS_SUSPENDED]);
    $expected = ['type' => 'about:blank', 'title' => 'Identifiants invalides', 'status' => 422, 'detail' => 'Identifiant ou mot de passe incorrect.'];

    $this->postJson('/api/v1/auth/login', ['username' => 'personne', 'password' => TEST_PASSWORD])->assertStatus(422)->assertExactJson($expected);
    $this->postJson('/api/v1/auth/login', ['username' => $user->username, 'password' => 'mauvais'])->assertStatus(422)->assertExactJson($expected);
    $this->postJson('/api/v1/auth/login', ['username' => $suspended->username, 'password' => TEST_PASSWORD])->assertStatus(422)->assertExactJson($expected);

    expect(AuditEvent::query()->where('action', 'auth.login_failed')->count())->toBe(3);
});

it('verrouille le compte après 5 échecs, même avec le bon mot de passe ensuite', function () {
    $user = makeUser();
    // Limiteur par IP désactivé ici : on teste le verrouillage du compte lui-même
    $this->withoutMiddleware(ThrottleRequests::class);

    foreach (range(1, 5) as $_) {
        $this->postJson('/api/v1/auth/login', ['username' => $user->username, 'password' => 'mauvais'])->assertStatus(422);
    }

    $this->postJson('/api/v1/auth/login', ['username' => $user->username, 'password' => TEST_PASSWORD])
        ->assertStatus(429)
        ->assertHeader('Retry-After')
        ->assertJsonPath('title', 'Trop de tentatives');
    expect(AuditEvent::query()->where('action', 'auth.locked')->exists())->toBeTrue();

    $this->travel(2)->minutes();
    $this->postJson('/api/v1/auth/login', ['username' => $user->username, 'password' => TEST_PASSWORD])->assertOk();
    expect($user->fresh()->failed_logins)->toBe(0);
});

it('limite à 5 tentatives de connexion par minute', function () {
    foreach (range(1, 5) as $_) {
        $this->postJson('/api/v1/auth/login', ['username' => 'x', 'password' => 'y'])->assertStatus(422);
    }
    $this->postJson('/api/v1/auth/login', ['username' => 'x', 'password' => 'y'])->assertStatus(429);
});

it('compte les tentatives par compte, pas par adresse IP, y compris pour le code MFA et l’invitation', function () {
    // Liens d'invitation testés par d'autres personnes depuis le même bureau (même adresse IP)
    foreach (range(1, 6) as $i) {
        $this->postJson('/api/v1/auth/invitation/check', ['email' => "agent{$i}@dcs.example", 'token' => 'faux'])->assertStatus(410);
    }

    $user = makeUser(['responsable_archives'], mfa: true);
    $this->postJson('/api/v1/auth/login', ['username' => $user->username, 'password' => TEST_PASSWORD])->assertOk();
    $this->postJson('/api/v1/auth/mfa', ['code' => totp()])->assertNoContent();
});

it('exige le code MFA avant d’ouvrir la session', function () {
    $user = makeUser(['responsable_archives'], mfa: true);

    $this->postJson('/api/v1/auth/login', ['username' => $user->username, 'password' => TEST_PASSWORD])
        ->assertOk()->assertExactJson(['mfa_required' => true]);
    $this->getJson('/api/v1/me')->assertUnauthorized();

    $this->postJson('/api/v1/auth/mfa', ['code' => '000000'])
        ->assertStatus(422)->assertJsonPath('errors.code.0', 'Code invalide ou expiré.');
    $this->getJson('/api/v1/me')->assertUnauthorized();

    $this->postJson('/api/v1/auth/mfa', ['code' => totp()])->assertNoContent();
    $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('mfa_enabled', true);

    $login = AuditEvent::query()->where('action', 'auth.login')->sole();
    expect($login->context)->toBe(['mfa' => 'TOTP']);
});

it('refuse un code MFA sans connexion préalable ou après expiration', function () {
    $user = makeUser(['responsable_archives'], mfa: true);
    $this->postJson('/api/v1/auth/mfa', ['code' => totp()])->assertStatus(422);

    $this->postJson('/api/v1/auth/login', ['username' => $user->username, 'password' => TEST_PASSWORD])->assertOk();
    $this->travel(6)->minutes();
    $this->postJson('/api/v1/auth/mfa', ['code' => totp()])->assertStatus(422);
    $this->getJson('/api/v1/me')->assertUnauthorized();
});

it('refuse de rejouer un code MFA déjà utilisé', function () {
    $user = makeUser(['responsable_archives'], mfa: true);
    $code = totp();

    $this->postJson('/api/v1/auth/login', ['username' => $user->username, 'password' => TEST_PASSWORD]);
    $this->postJson('/api/v1/auth/mfa', ['code' => $code])->assertNoContent();
    $this->postJson('/api/v1/auth/logout')->assertNoContent();

    $this->postJson('/api/v1/auth/login', ['username' => $user->username, 'password' => TEST_PASSWORD]);
    $this->postJson('/api/v1/auth/mfa', ['code' => $code])->assertStatus(422);
});

it('déconnecte et ferme la session', function () {
    $user = makeUser();
    $this->postJson('/api/v1/auth/login', ['username' => $user->username, 'password' => TEST_PASSWORD])->assertOk();

    $this->postJson('/api/v1/auth/logout')->assertNoContent();
    $this->getJson('/api/v1/me')->assertUnauthorized();
});

it('ferme une session ouverte depuis plus de 10 heures', function () {
    $user = makeUser();
    $this->actingAs($user, 'web')
        ->withSession([AuthController::STARTED_AT_KEY => now()->subHours(10)->subMinute()->getTimestamp()])
        ->getJson('/api/v1/me')
        ->assertUnauthorized()
        ->assertJsonPath('title', 'Session expirée');
});

it('ferme la session d’un compte suspendu entre-temps', function () {
    $user = makeUser();
    $user->forceFill(['status' => User::STATUS_SUSPENDED])->save();
    signIn($user)->getJson('/api/v1/me')->assertUnauthorized();
});

it('limite au profil un rôle soumis à la MFA tant qu’elle n’est pas activée', function () {
    $user = makeUser(['auditeur']);

    $this->postJson('/api/v1/auth/login', ['username' => $user->username, 'password' => TEST_PASSWORD])
        ->assertOk()->assertExactJson(['mfa_required' => false]);

    $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('mfa_required', true)->assertJsonPath('mfa_enabled', false);
    $this->getJson('/api/v1/audit-events')->assertForbidden()->assertJsonPath('type', RequireMfaEnrolment::TYPE);
});

it('renvoie les erreurs au format RFC 9457', function () {
    $this->postJson('/api/v1/auth/login', [])
        ->assertStatus(422)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('status', 422)
        ->assertJsonPath('errors.username.0', 'Champ obligatoire.')
        ->assertJsonPath('errors.password.0', 'Champ obligatoire.');

    $this->call('POST', '/api/v1/auth/login', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_REFERER' => 'http://localhost/'], "{\"username\":\"\xE9\"}")
        ->assertStatus(400);
});

it('répond 401 en JSON à un invité, même sans en-tête Accept', function () {
    $this->get('/api/v1/me', ['Accept' => 'text/html'])
        ->assertUnauthorized()
        ->assertHeader('Content-Type', 'application/problem+json');
});
