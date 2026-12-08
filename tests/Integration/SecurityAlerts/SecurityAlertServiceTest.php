<?php

use App\Domains\SecurityAlerts\Data\SecurityAlertData;
use App\Domains\SecurityAlerts\Data\SecurityAlertStatus;
use App\Domains\SecurityAlerts\Notifications\SecurityAlertCreatedNotification;
use App\Domains\SecurityAlerts\Services\SecurityAlertService;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

function internalSecurityAlertData(string $eventId, array $overrides = []): SecurityAlertData
{
    return SecurityAlertData::fromPayload($eventId, array_replace([
        'type' => 'inventory.invalid_item',
        'detector' => 'watchdog.invalid_item',
        'severity' => 'high',
        'occurred_at' => '2026-12-02T16:30:00Z',
        'title' => 'Invalid item detected',
        'description' => 'A disallowed item was detected.',
        'deduplication_key' => 'invalid-item:player-123',
        'evidence' => [
            'findings' => [
                ['item_metadata' => ['material' => 'example:illegal_item']],
            ],
        ],
        'player' => [
            'uuid' => '123e4567-e89b-12d3-a456-426614174000',
            'name' => 'ExamplePlayer',
        ],
    ], $overrides));
}

it('allows internal audit analysis to create alerts without calling the HTTP endpoint', function () {
    $eventId = (string) Str::uuid();

    $alert = app(SecurityAlertService::class)->createOrGroup(
        internalSecurityAlertData($eventId),
    );

    $this->assertModelExists($alert);
    expect($alert->event_id)->toBe($eventId);
    expect(Schema::hasColumn('security_alerts', 'server_id'))->toBeFalse();
    expect($alert->getAttributes())->not->toHaveKey('server_id');
});

it('groups repeated detections while preserving the first event and bounded evidence', function () {
    $service = app(SecurityAlertService::class);
    $first = $service->createOrGroup(internalSecurityAlertData((string) Str::uuid()));
    $latestOccurredAt = '2026-12-02T17:00:00Z';

    $grouped = $service->createOrGroup(
        internalSecurityAlertData((string) Str::uuid(), [
            'occurred_at' => $latestOccurredAt,
            'evidence' => [
                'findings' => [
                    ['item_metadata' => ['material' => 'different:item']],
                ],
            ],
        ]),
    );

    expect($grouped->id)->toBe($first->id);
    expect($grouped->occurrence_count)->toBe(2);
    expect($grouped->last_seen_at->toIso8601String())->toBe('2026-12-02T17:00:00+00:00');
    expect($grouped->evidence)->toBe([
        'findings' => [
            ['item_metadata' => ['material' => 'example:illegal_item']],
        ],
    ]);
    $this->assertDatabaseCount('security_alerts', 1);
});

it('does not reopen a closed alert when a new event uses the same deduplication key', function () {
    $service = app(SecurityAlertService::class);
    $closedAlert = $service->createOrGroup(internalSecurityAlertData((string) Str::uuid()));
    $closedAlert->forceFill([
        'status' => SecurityAlertStatus::CLOSED,
        'active_deduplication_key' => null,
    ])->save();

    $newAlert = $service->createOrGroup(internalSecurityAlertData((string) Str::uuid()));

    expect($newAlert->id)->not->toBe($closedAlert->id);
    expect($closedAlert->fresh()->status)->toBe(SecurityAlertStatus::CLOSED);
    expect($newAlert->status)->toBe(SecurityAlertStatus::OPEN);
    $this->assertDatabaseCount('security_alerts', 2);
});

it('does not send another Discord notification for duplicate or grouped events', function () {
    Notification::fake();
    config(['discord.webhook_security_alert_channel' => 'https://discord.example.test/security-alerts']);
    $service = app(SecurityAlertService::class);
    $eventId = (string) Str::uuid();
    $alert = $service->createOrGroup(internalSecurityAlertData($eventId));

    $service->createOrGroup(internalSecurityAlertData($eventId));
    $service->createOrGroup(internalSecurityAlertData((string) Str::uuid()));

    Notification::assertSentToTimes($alert, SecurityAlertCreatedNotification::class, 1);
    $this->assertDatabaseCount('security_alerts', 1);
    expect($alert->fresh()->occurrence_count)->toBe(2);
});

it('sends Discord notifications only for high and critical alerts', function (string $severity, int $notificationCount) {
    Notification::fake();
    config(['discord.webhook_security_alert_channel' => 'https://discord.example.test/security-alerts']);

    $alert = app(SecurityAlertService::class)->createOrGroup(
        internalSecurityAlertData((string) Str::uuid(), ['severity' => $severity]),
    );

    Notification::assertSentToTimes($alert, SecurityAlertCreatedNotification::class, $notificationCount);
})->with([
    'low severity' => ['low', 0],
    'medium severity' => ['medium', 0],
    'high severity' => ['high', 1],
    'critical severity' => ['critical', 1],
]);
