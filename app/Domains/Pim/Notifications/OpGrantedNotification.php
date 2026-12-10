<?php

namespace App\Domains\Pim\Notifications;

use App\Core\Data\JobQueue;
use App\Core\Data\NotificationChannel;
use App\Core\Domains\Discord\Data\DiscordAuthor;
use App\Core\Domains\Discord\Data\DiscordEmbed;
use App\Core\Domains\Discord\Data\DiscordEmbedField;
use App\Core\Domains\Discord\Data\DiscordMessage;
use App\Models\PlayerOpElevation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class OpGrantedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new notification instance.
     *
     * @return void
     */
    public function __construct(
        private readonly PlayerOpElevation $elevation,
    ) {}

    /**
     * Get the notification's delivery channels.
     *
     * @param  mixed  $notifiable
     * @return array
     */
    public function via($notifiable)
    {
        return [NotificationChannel::DISCORD->value];
    }

    /**
     * Determine which queues should be used for each notification channel.
     */
    public function viaQueues(): array
    {
        return [
            NotificationChannel::DISCORD->value => JobQueue::CRITICAL->value,
        ];
    }

    public function toDiscord($notifiable)
    {
        return new DiscordMessage(
            embeds: [
                new DiscordEmbed(
                    title: 'Player elevated to OP',
                    description: $this->elevation->reason,
                    author: DiscordAuthor::withMinecraftAvatar(
                        name: $this->elevation->player->alias ?? $this->elevation->player->uuid,
                        uuid: $this->elevation->player->uuid,
                    ),
                    fields: [
                        new DiscordEmbedField(
                            name: 'UUID',
                            value: $this->elevation->player->uuid,
                        ),

                        new DiscordEmbedField(
                            name: 'At',
                            value: $this->elevation->started_at,
                        ),
                        new DiscordEmbedField(
                            name: 'Until',
                            value: $this->elevation->ended_at,
                        ),
                    ],
                ),
            ],
        );
    }
}
