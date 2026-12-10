<?php

namespace App\Domains\EmailChange\Notifications;

use App\Core\Data\NotificationChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class VerifyNewEmailAddressNotification extends Notification
{
    use Queueable;

    public function __construct(
        private string $confirmLink,
        private int $expiryTimeInMins,
    ) {}

    /**
     * Get the notification's delivery channels.
     */
    public function via($notifiable): array
    {
        return [NotificationChannel::MAIL];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Confirm Email Address Change')
            ->greeting('Email Change Request')
            ->line('You or somebody else has requested to use this email address for their account. Use the below link if you wish to proceed.')
            ->action('Yes, use this email address', $this->confirmLink)
            ->line('If you did not request this, please ignore this email.')
            ->line('The above link will expire in '.$this->expiryTimeInMins.' minutes.');
    }

    /**
     * Get the array representation of the notification.
     */
    public function toArray($notifiable): array
    {
        return [];
    }
}
