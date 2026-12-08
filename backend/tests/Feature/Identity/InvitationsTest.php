<?php

use App\Modules\Audit\Models\AuditEvent;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Notifications\UserInvitation;
use App\Modules\Organization\Models\Service;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;

/** Lien reçu par courriel par l'utilisateur, décomposé en { email, token }. */
function invitationLink(User $user): array
{
    $url = null;
    Notification::assertSentTo($user, UserInvitation::class, function (UserInvitation $n) use ($user, &$url) {
        $url = $n->toMail($user)->actionUrl;

        return true;
    });
    expect($url)->toStartWith(config('docflow.frontend_url').'/invitation?');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    return ['email' => $query['email'], 'token' => $query['token']];
}

function invitedUser(): User
{
    $admin = makeUser(['admin_fonctionnel'], service: 'DIR', mfa: true);
    $id = signIn($admin)->postJson('/api/v1/admin/users', [
        'name' => 'Aïssatou Fall', 'username' => 'a.fall', 'email' => 'a.fall@dcs.example',
        'service_id' => Service::query()->where('code', 'ACH')->value('id'),
        'roles' => ['agent'], 'max_confidentiality' => 'interne',
    ])->assertCreated()->assertJsonPath('meta.invitation_sent', true)->json('data.id');

    return User::query()->findOrFail($id);
}

beforeEach(fn () => Notification::fake());

it('envoie l’invitation à la création, puis active le compte avec le mot de passe choisi', function () {
    $user = invitedUser();
    $link = invitationLink($user);

    $this->postJson('/api/v1/auth/invitation/check', $link)->assertOk()
        ->assertJsonPath('data.username', 'a.fall')
        ->assertJsonPath('data.mfa_required', false);
    $this->postJson('/api/v1/auth/invitation', [...$link, 'password' => 'Baobab-Ziguinchor-26', 'password_confirmation' => 'autre'])
        ->assertStatus(422)->assertJsonPath('errors.password.0', 'Les deux mots de passe ne correspondent pas.');
    $this->postJson('/api/v1/auth/invitation', [...$link, 'password' => 'Baobab-Ziguinchor-26', 'password_confirmation' => 'Baobab-Ziguinchor-26'])
        ->assertNoContent();

    expect($user->fresh()->status)->toBe(User::STATUS_ACTIVE)
        ->and(AuditEvent::query()->where('action', 'user.activate')->value('actor_id'))->toBe($user->id);
    $this->postJson('/api/v1/auth/login', ['username' => 'a.fall', 'password' => 'Baobab-Ziguinchor-26'])->assertOk();

    // Le lien ne sert qu'une fois
    $this->postJson('/api/v1/auth/invitation/check', $link)->assertStatus(410);
});

it('renvoie l’invitation en annulant l’ancien lien, seulement pour un compte invité', function () {
    $user = invitedUser();
    $first = invitationLink($user);
    $admin = makeUser(['admin_fonctionnel'], service: 'DIR', mfa: true);

    Notification::fake();
    signIn($admin)->postJson("/api/v1/admin/users/{$user->id}/invitation")->assertOk()->assertJsonPath('meta.invitation_sent', true);
    $second = invitationLink($user);

    $this->postJson('/api/v1/auth/invitation/check', $first)->assertStatus(410);
    $this->postJson('/api/v1/auth/invitation/check', ['email' => $user->email, 'token' => 'faux'])->assertStatus(410);
    $this->postJson('/api/v1/auth/invitation/check', $second)->assertOk();
    expect(AuditEvent::query()->where('action', 'user.invite')->count())->toBe(2);

    signIn($admin)->postJson('/api/v1/admin/users/'.makeUser()->id.'/invitation')->assertStatus(409);
    signIn(makeUser(['responsable_archives'], mfa: true))->postJson("/api/v1/admin/users/{$user->id}/invitation")->assertForbidden();
});

it('crée le compte même si le courriel ne part pas, et le signale', function () {
    Exceptions::fake();
    Notification::swap(new class
    {
        public function send(): void
        {
            throw new RuntimeException('SMTP indisponible');
        }

        public function sendNow(): void
        {
            throw new RuntimeException('SMTP indisponible');
        }
    });
    $admin = makeUser(['admin_fonctionnel'], service: 'DIR', mfa: true);

    signIn($admin)->postJson('/api/v1/admin/users', [
        'name' => 'Aïssatou Fall', 'username' => 'a.fall', 'email' => 'a.fall@dcs.example',
        'service_id' => Service::query()->where('code', 'ACH')->value('id'),
        'roles' => ['agent'], 'max_confidentiality' => 'interne',
    ])->assertCreated()->assertJsonPath('meta.invitation_sent', false);

    expect(AuditEvent::query()->where('action', 'user.invite')->value('result'))->toBe(AuditEvent::RESULT_FAILURE);
    Exceptions::assertReported(RuntimeException::class);
});
