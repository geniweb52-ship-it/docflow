<?php

use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Identity\Services\SessionRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;

it('décrit l’utilisateur, ses permissions et son périmètre', function () {
    $user = makeUser(['agent'], service: 'ACH', level: 'interne');

    signIn($user)->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('service.code', 'ACH')
        ->assertJsonPath('roles', ['agent'])
        ->assertJsonPath('scopes.0.service_name', 'Achats')
        ->assertJsonPath('scopes.0.max_confidentiality', 'interne')
        ->assertJsonPath('counters.overdue_loans', 0)
        ->assertJsonMissingPath('mfa_secret')
        ->assertJsonMissingPath('password')
        ->assertJson(fn ($json) => $json->where('permissions', fn ($p) => collect($p)->contains('loan.request') && ! collect($p)->contains('admin.access'))->etc());
});

it('refuse /me sans session', function () {
    $this->getJson('/api/v1/me')->assertUnauthorized()->assertJsonPath('status', 401);
});

it('change le mot de passe après vérification de l’actuel', function () {
    $user = makeUser();

    signIn($user)->postJson('/api/v1/me/password', ['current' => 'faux', 'password' => 'court'])
        ->assertStatus(422)
        ->assertJsonPath('errors.current.0', 'Mot de passe actuel incorrect.')
        ->assertJsonPath('errors.password.0', 'Au moins 12 caractères.');

    signIn($user)->postJson('/api/v1/me/password', ['current' => TEST_PASSWORD, 'password' => 'Un nouveau mot de passe solide'])->assertNoContent();

    expect(Hash::check('Un nouveau mot de passe solide', $user->fresh()->password))->toBeTrue()
        ->and(Hash::info($user->fresh()->password)['algoName'])->toBe('argon2id')
        ->and(AuditEvent::query()->where('action', 'auth.password')->exists())->toBeTrue();
});

it('active la MFA après confirmation d’un code', function () {
    $user = makeUser(['agent']);

    $setup = signIn($user)->postJson('/api/v1/me/mfa/setup')->assertOk()->json('data');
    expect($setup['qr_svg'])->toContain('<svg');
    expect($setup['otpauth_url'])->toStartWith('otpauth://totp/');

    $this->postJson('/api/v1/me/mfa/confirm', ['code' => '000000'])->assertStatus(422);
    $this->postJson('/api/v1/me/mfa/confirm', ['code' => app(Google2FA::class)->getCurrentOtp($setup['secret'])])->assertNoContent();

    expect($user->fresh()->hasMfa())->toBeTrue()
        // Le secret est chiffré en base
        ->and(DB::table('users')->where('id', $user->id)->value('mfa_secret'))->not->toBe($setup['secret']);
});

it('liste les sessions sans exposer leur identifiant', function () {
    $user = makeUser();
    DB::table('sessions')->insert(['id' => 'session-ipad', 'user_id' => $user->id, 'ip_address' => '10.12.3.51', 'user_agent' => 'Mozilla/5.0 (iPad) Safari/605', 'payload' => '', 'last_activity' => now()->getTimestamp()]);

    $sessions = signIn($user)->getJson('/api/v1/me/sessions')->assertOk()->json('data');
    expect($sessions)->toHaveCount(1)
        ->and($sessions[0])->toMatchArray(['id' => SessionRegistry::publicId('session-ipad'), 'device' => 'Safari · iPadOS', 'ip' => '10.12.3.51', 'current' => false]);

    // Session inconnue (ou courante) : refus
    signIn($user)->deleteJson('/api/v1/me/sessions/'.str_repeat('a', 64))->assertStatus(409);
});

it('ferme une autre session de l’utilisateur', function () {
    $user = makeUser();
    DB::table('sessions')->insert(['id' => 'autre-session', 'user_id' => $user->id, 'ip_address' => '10.0.0.1', 'user_agent' => 'Safari iPad', 'payload' => '', 'last_activity' => now()->getTimestamp()]);

    signIn($user)->deleteJson('/api/v1/me/sessions/'.SessionRegistry::publicId('autre-session'))->assertNoContent();
    expect(DB::table('sessions')->where('id', 'autre-session')->exists())->toBeFalse();
});
