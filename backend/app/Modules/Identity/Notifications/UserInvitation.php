<?php

namespace App\Modules\Identity\Notifications;

use App\Modules\Identity\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Courriel d'invitation d'un nouveau compte : lien vers la page où l'utilisateur choisit son mot de passe.
 */
class UserInvitation extends Notification
{
    public function __construct(private readonly string $url) {}

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $hours = (int) config('docflow.invitation_ttl_hours');

        return (new MailMessage)
            ->subject('Invitation à DocFlow')
            ->greeting("Bonjour {$notifiable->name},")
            ->line('Un compte DocFlow vient d’être créé pour vous.')
            ->line("Votre identifiant de connexion : **{$notifiable->username}**")
            ->action('Définir mon mot de passe', $this->url)
            ->line("Ce lien est valable {$hours} heures et ne peut servir qu’une fois.")
            ->line('Si vous n’attendiez pas ce message, ignorez-le : aucun compte ne sera activé sans vous.')
            ->salutation('L’équipe DocFlow');
    }
}
