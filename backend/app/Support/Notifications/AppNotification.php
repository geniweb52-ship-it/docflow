<?php

namespace App\Support\Notifications;

use App\Modules\Identity\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Notification de DocFlow : toujours dans l'application (cloche), et aussi par courriel quand l'envoi est activé
 * (DOCFLOW_MAIL_NOTIFICATIONS) et que la personne ne l'a pas coupé dans son profil (CDC technique §5.1).
 *
 * Le courriel reprend le titre et le texte de la notification, qui ne contiennent aucune donnée sensible
 * (WFL-004 : références, jamais d'intitulé ni de contenu), et un lien vers DocFlow où la session est exigée.
 * L'écriture en base se fait tout de suite ; seul le courriel passe par la file d'attente.
 */
abstract class AppNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** @return array{title: string, body: string, href: string} */
    abstract public function toArray(object $notifiable): array;

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        $mail = (bool) config('docflow.notifications.mail')
            && $notifiable instanceof User
            && $notifiable->email_notifications
            && $notifiable->status === User::STATUS_ACTIVE
            && $notifiable->email !== '';

        return $mail ? ['database', 'mail'] : ['database'];
    }

    /** @return array<string, string> */
    public function viaConnections(): array
    {
        return ['database' => 'sync'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $data = $this->toArray($notifiable);
        $name = $notifiable instanceof User ? $notifiable->name : '';

        return (new MailMessage)
            ->subject('DocFlow — '.$data['title'])
            ->greeting(trim("Bonjour {$name},"))
            ->line($data['body'])
            ->action('Ouvrir dans DocFlow', config('docflow.frontend_url').$data['href'])
            ->line('Vous recevez ce message parce que les notifications par courriel sont activées dans votre profil DocFlow.')
            ->salutation('L’équipe DocFlow');
    }
}
