<?php

namespace App\Domains\Mfa\Notifications;

use App\Core\Data\JobQueue;
use App\Core\Data\NotificationChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class MfaDisabledNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new notification instance.
     *
     * @return void
     */
    public function __construct() {}

    /**
     * Get the notification's delivery channels.
     *
     *
     * @return array
     */
    public function via($notifiable)
    {
        return [NotificationChannel::MAIL->value];
    }

    /**
     * Determine which queues should be used for each notification channel.
     */
    public function viaQueues(): array
    {
        return [
            NotificationChannel::MAIL->value => JobQueue::CRITICAL->value,
        ];
    }

    /**
     * Get the mail representation of the notification.
     *
     *
     * @return MailMessage
     */
    public function toMail($notifiable)
    {
        return (new MailMessage)
            ->subject('2FA Has Been Disabled on your Account')
            ->greeting('2FA Disabled')
            ->line('Your account is no longer protected by 2-factor authentication.')
            ->line('If this wasn\'t you, please speak to a member of PCB staff immediately.');
    }

    /**
     * Get the array representation of the notification.
     *
     *
     * @return array
     */
    public function toArray($notifiable)
    {
        return [

        ];
    }
}
