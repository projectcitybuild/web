<?php

use App\Core\Data\JobQueue;
use App\Core\Data\NotificationChannel;
use App\Core\Domains\Discord\Data\DiscordMessage;
use App\Core\Domains\Discord\DiscordWebhook;
use App\Domains\SecurityAlerts\Notifications\SecurityAlertCreatedNotification;
use App\Domains\SecurityAlerts\Notifications\SecurityAlertResolvedNotification;
use App\Http\Routes\RoutesWebAdmin;
use App\Models\SecurityAlert;
use Illuminate\Http\Client\RequestException;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

it('queues alert notifications on the critical queue with retry handling', function () {
    Queue::fake([SendQueuedNotifications::class]);
    $alert = SecurityAlert::factory()->create();

    Notification::route(NotificationChannel::DISCORD->value, 'https://discord.example.test/webhooks/security-alerts')
        ->notify(new SecurityAlertCreatedNotification($alert->id));

    $job = Queue::pushed(SendQueuedNotifications::class)->sole();
    expect($job->queue)->toBe(JobQueue::CRITICAL->value);
    expect($job->tries)->toBe(5);
    expect($job->backoff())->toBe([10, 60, 300]);
});

it('queues resolved alert notifications on the critical queue with retry handling', function () {
    Queue::fake([SendQueuedNotifications::class]);
    $alert = SecurityAlert::factory()->create([
        'status' => 'closed',
        'resolution_reason' => 'false_positive',
    ]);

    Notification::route(NotificationChannel::DISCORD->value, 'https://discord.example.test/webhooks/security-alerts')
        ->notify(new SecurityAlertResolvedNotification($alert->id));

    $job = Queue::pushed(SendQueuedNotifications::class)->sole();
    expect($job->queue)->toBe(JobQueue::CRITICAL->value);
    expect($job->tries)->toBe(5);
    expect($job->backoff())->toBe([10, 60, 300]);
});

it('mentions the configured staff role', function () {
    config(['discord.security_alert_staff_role_id' => '12345678901234567']);
    $alert = SecurityAlert::factory()->create([
        'severity' => 'low',
        'player_name' => 'ExamplePlayer',
        'description' => 'A suspicious item was detected.',
    ]);

    $message = (new SecurityAlertCreatedNotification($alert->id))->toDiscord($alert);

    expect($message->content)->toBe('<@&12345678901234567>');
    expect($message->allowedMentions)->toBe([
        'parse' => [],
        'roles' => ['12345678901234567'],
    ]);
    expect($message->embeds[0]->description)->toBe('A suspicious item was detected.');
    expect($message->embeds[0]->url)->toBe(route(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_SHOW, $alert));
    expect($message->embeds[0]->fields[0]->value)->toBe('LOW');
    expect($message->embeds[0]->fields[1]->value)->toBe('ExamplePlayer');
});

it('includes resolution details in the Discord notification', function () {
    $alert = SecurityAlert::factory()->create([
        'status' => 'closed',
        'resolution_reason' => 'false_positive',
    ]);

    $message = (new SecurityAlertResolvedNotification($alert->id))->toDiscord($alert);

    expect($message->embeds[0]->title)->toBe('Resolved: Invalid item detected');
    expect($message->embeds[0]->color)->toBe('36A64F');
    expect($message->embeds[0]->fields[3]->value)->toBe('FALSE POSITIVE');
});

it('surfaces transient Discord webhook failures so queued delivery can retry', function () {
    Http::fake([
        'https://discord.example.test/webhooks/*' => Http::sequence()
            ->push('Discord is unavailable.', 503)
            ->push('', 204),
    ]);
    $webhook = app(DiscordWebhook::class);
    $failed = false;

    try {
        $webhook->send(
            'https://discord.example.test/webhooks/security-alerts',
            new DiscordMessage(content: 'Security alert'),
            wait: true,
        );
    } catch (RequestException) {
        $failed = true;
    }

    expect($failed)->toBeTrue();

    $webhook->send(
        'https://discord.example.test/webhooks/security-alerts',
        new DiscordMessage(content: 'Security alert'),
        wait: true,
    );

    Http::assertSentCount(2);
});
