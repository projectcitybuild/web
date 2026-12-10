<?php

namespace App\Domains\SecurityAlerts\Notifications;

use App\Core\Data\JobQueue;
use App\Core\Data\NotificationChannel;
use App\Core\Domains\Discord\Data\DiscordEmbed;
use App\Core\Domains\Discord\Data\DiscordEmbedField;
use App\Core\Domains\Discord\Data\DiscordMessage;
use App\Http\Routes\RoutesWebAdmin;
use App\Models\SecurityAlert;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

final class SecurityAlertResolvedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;
    public array $backoff = [10, 60, 300];

    public function __construct(
        private readonly string $alertId,
    ) {}

    public function via(object $notifiable): array
    {
        return [NotificationChannel::DISCORD->value];
    }

    public function viaQueues(): array
    {
        return [
            NotificationChannel::DISCORD->value => JobQueue::CRITICAL->value,
        ];
    }

    public function toDiscord(object $notifiable): DiscordMessage
    {
        $alert = SecurityAlert::query()->findOrFail($this->alertId);

        return new DiscordMessage(
            embeds: [
                new DiscordEmbed(
                    title: Str::limit('Resolved: '.$alert->title, 256),
                    description: Str::limit($alert->description, 4096),
                    url: route(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_SHOW, $alert),
                    color: '36A64F',
                    fields: [
                        new DiscordEmbedField('Severity', strtoupper($alert->severity->value), true),
                        new DiscordEmbedField('Player', $alert->player_name ?? $alert->player_uuid ?? 'Unknown player', true),
                        new DiscordEmbedField('Alert type', $alert->type, true),
                        new DiscordEmbedField(
                            'Resolution',
                            strtoupper(str_replace('_', ' ', $alert->resolution_reason?->value ?? 'unknown')),
                            true,
                        ),
                        new DiscordEmbedField('Resolved by', $alert->closedBy?->username ?? 'Unknown reviewer', true),
                    ],
                ),
            ],
        );
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Resolved security alert Discord notification exhausted its retries.', [
            'alert_id' => $this->alertId,
            'exception' => $exception,
        ]);
    }
}
