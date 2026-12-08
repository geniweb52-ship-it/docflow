<?php

use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Notifications\AccountLocked;
use App\Modules\Identity\Notifications\InactiveAccountsToReview;
use App\Modules\Identity\Notifications\UnusualLogin;
use App\Modules\Identity\Services\LoginAnomalies;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;

const CHROME_WINDOWS = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';
const FIREFOX_LINUX = 'Mozilla/5.0 (X11; Linux x86_64; rv:133.0) Gecko/20100101 Firefox/133.0';

function loginFrom(User $user, string $userAgent, string $ip): void
{
    Auth::forgetGuards();
    test()->withHeaders(['User-Agent' => $userAgent])->withServerVariables(['REMOTE_ADDR' => $ip])
        ->postJson('/api/v1/auth/login', ['username' => $user->username, 'password' => TEST_PASSWORD])->assertOk();
    test()->postJson('/api/v1/auth/logout')->assertNoContent();
}

it('signale une connexion depuis un nouvel appareil, sauf la première et sur le même réseau', function () {
    Notification::fake();
    $user = makeUser();

    loginFrom($user, CHROME_WINDOWS, '10.1.2.3');
    loginFrom($user, CHROME_WINDOWS, '10.1.2.99'); // même /24 : adresse dynamique
    Notification::assertNothingSent();

    loginFrom($user, FIREFOX_LINUX, '41.82.10.5');
    Notification::assertSentTo($user, UnusualLogin::class, fn (UnusualLogin $n) => str_contains($n->toArray($user)['body'], 'Firefox · Linux (réseau 41.82.10.0/24)'));

    $event = AuditEvent::query()->where('action', 'auth.new_device')->sole();
    expect($event->context)->toEqual(['appareil' => 'Firefox · Linux', 'reseau' => '41.82.10.0/24']);
});

it('signale à nouveau un appareil qui n’a pas servi depuis longtemps', function () {
    Notification::fake();
    $user = makeUser();
    loginFrom($user, CHROME_WINDOWS, '10.1.2.3');
    loginFrom($user, FIREFOX_LINUX, '41.82.10.5');
    Notification::assertSentToTimes($user, UnusualLogin::class, 1);

    $this->travel(91)->days();
    loginFrom($user, FIREFOX_LINUX, '41.82.10.5');
    Notification::assertSentToTimes($user, UnusualLogin::class, 2);
});

it('réduit une adresse à son réseau', function () {
    expect(LoginAnomalies::network('192.168.1.77'))->toBe('192.168.1.0/24')
        ->and(LoginAnomalies::network('2001:db8:abcd:12::1'))->toBe('2001:db8:abcd::/48')
        ->and(LoginAnomalies::network('n’importe quoi'))->toBe('inconnu');
});

it('prévient les administrateurs au premier verrouillage d’un compte, une seule fois', function () {
    Notification::fake();
    $this->withoutMiddleware(ThrottleRequests::class);
    $admin = makeUser(['admin_fonctionnel']);
    $user = makeUser();

    foreach (range(1, 5) as $_) {
        $this->postJson('/api/v1/auth/login', ['username' => $user->username, 'password' => 'mauvais'])->assertStatus(422);
    }
    Notification::assertSentTo($admin, AccountLocked::class, fn (AccountLocked $n) => $n->toArray($admin)['title'] === "Compte verrouillé — {$user->username}");
    Notification::assertNotSentTo($user, AccountLocked::class);

    $this->travel(2)->minutes();
    $this->postJson('/api/v1/auth/login', ['username' => $user->username, 'password' => 'mauvais'])->assertStatus(422);
    Notification::assertSentToTimes($admin, AccountLocked::class, 1);
});

it('signale les comptes actifs inutilisés aux administrateurs, sans les suspendre', function () {
    Notification::fake();
    $admin = makeUser(['admin_fonctionnel'], mfa: true, attributes: ['last_login_at' => now()]);
    $dormant = makeUser(attributes: ['last_login_at' => now()->subDays(120)]);
    makeUser(attributes: ['last_login_at' => now()->subDays(10)]);
    makeUser(attributes: ['last_login_at' => now()->subDays(200), 'status' => User::STATUS_SUSPENDED]);

    $this->artisan('users:review-inactive')->assertSuccessful();

    Notification::assertSentTo($admin, InactiveAccountsToReview::class, fn (InactiveAccountsToReview $n) => str_starts_with($n->toArray($admin)['body'], '1 compte actif'));
    expect($dormant->fresh()->status)->toBe(User::STATUS_ACTIVE)
        ->and(AuditEvent::query()->where('action', 'user.inactive_review')->sole()->context)->toEqual(['comptes' => '1', 'jours' => '90']);

    signIn($admin)->getJson('/api/v1/admin/users?inactive=1')->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $dormant->id)->assertJsonPath('data.0.inactive', true);
    signIn($admin)->getJson('/api/v1/tasks')->assertOk()
        ->assertJsonPath('data.0.kind', 'comptes')->assertJsonPath('data.0.reference', '1 compte');
});

it('ouvre la session même si la détection des connexions anormales échoue', function () {
    $this->mock(LoginAnomalies::class)->shouldReceive('recordSuccess')->andThrow(new RuntimeException('table absente'));
    $user = makeUser(['responsable_archives'], mfa: true);

    $this->postJson('/api/v1/auth/login', ['username' => $user->username, 'password' => TEST_PASSWORD])->assertOk();
    $this->postJson('/api/v1/auth/mfa', ['code' => totp()])->assertNoContent();
    $this->getJson('/api/v1/me')->assertOk();
});
