<?php

namespace App\Domains\BuilderRankApplications\Notifications;

use App\Core\Data\JobQueue;
use App\Core\Data\NotificationChannel;
use App\Models\BuilderRankApplication;
use App\Models\Role;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BuilderRankAppApprovedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new notification instance.
     *
     * @return void
     */
    public function __construct(
        private BuilderRankApplication $builderRankApplication,
        private Role $rolePromotedTo,
    ) {}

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
            NotificationChannel::MAIL->value => JobQueue::INTERACTIVE->value,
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
            ->subject('Your builder rank application has been approved')
            ->greeting('Congratulations!')
            ->line('Your builder rank application has been approved and you\'ve been promoted to '.$this->rolePromotedTo->name)
            ->line('If you have any questions, please feel free to reach out to the staff or architect team');
    }

    /**
     * Get the array representation of the notification.
     *
     *
     * @return array
     */
    public function toArray($notifiable)
    {
        return [];
    }
}
