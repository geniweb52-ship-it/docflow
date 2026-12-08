<?php

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Notifications\UserInvitation;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Password;
use Throwable;

/**
 * Invitation des nouveaux comptes : un lien à usage unique (jeton haché en base, durée limitée)
 * permet de choisir son premier mot de passe ; le compte passe alors de « invité » à « actif ».
 */
class Invitations
{
    private function broker(): PasswordBroker
    {
        /** @var PasswordBroker */
        return Password::broker('invitations');
    }

    /**
     * Crée un nouveau jeton (l'ancien lien cesse de fonctionner) et envoie le courriel.
     * Renvoie false si l'envoi échoue : le compte reste créé, l'invitation peut être renvoyée.
     */
    public function send(User $user): bool
    {
        $url = $this->link($user);

        try {
            $user->notify(new UserInvitation($url));

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /** Crée un nouveau jeton (l'ancien lien cesse de fonctionner) et renvoie le lien d'invitation, sans l'envoyer. */
    public function link(User $user): string
    {
        $token = $this->broker()->createToken($user);

        return config('docflow.frontend_url').'/invitation?'.http_build_query(['email' => $user->email, 'token' => $token]);
    }

    /** Compte invité correspondant au lien, ou null si le lien est invalide, expiré ou déjà utilisé. */
    public function find(string $email, string $token): ?User
    {
        $user = User::query()->where('email', $email)->where('status', User::STATUS_INVITED)->first();

        return $user !== null && $this->broker()->tokenExists($user, $token) ? $user : null;
    }

    public function accept(User $user, string $password): void
    {
        $user->forceFill([
            'password' => $password,
            'password_changed_at' => Carbon::now(),
            'status' => User::STATUS_ACTIVE,
        ])->save();
        $this->broker()->deleteToken($user);
    }
}
