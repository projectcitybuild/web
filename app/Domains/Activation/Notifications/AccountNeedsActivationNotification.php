<?php

namespace App\Domains\Activation\Notifications;

use App\Core\Data\JobQueue;
use App\Core\Data\NotificationChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class AccountNeedsActivationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private string $activationURL
    ) {}

    /**
     * Get the notification's delivery channels.
     */
    public function via($notifiable): array
    {
        return [NotificationChannel::MAIL->value];
    }

    /**
     * Determine which queues should be used for each notification channel.
     */
    public function viaQueues(): array
    {
        return [
            NotificationChannel::MAIL->value => JobQueue::INTERACTIVE->value,
        ];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Activate Your PCB Account')
            ->greeting('Just One More Step')
            ->line('Click the button below to activate your Project City Build account.')
            ->action('Activate Account', $this->activationURL)
            ->line('Please note that this link will expire in 24 hours.')
            ->line('Didn\'t sign up? You can safely ignore this email.');
    }

    /**
     * Get the array representation of the notification.
     */
    public function toArray($notifiable): array
    {
        return [];
    }
}
