<?php

use App\Domains\SecurityAlerts\Jobs\ProcessSecurityAlertJob;
use App\Domains\SecurityAlerts\Services\SecurityAlertService;
use App\Domains\ServerEvents\Services\ServerEventIdempotency;
use App\Models\SecurityAlert;
use App\Models\ServerToken;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

it('ingests every flagged connection through the existing security alert pipeline', function () {
    Queue::fake([ProcessSecurityAlertJob::class]);
    $serverToken = ServerToken::factory()->create();

    foreach (range(1, 2) as $connection) {
        $eventId = (string) Str::uuid();
        $this->withServerToken($serverToken)
            ->postJson('http://api.localhost/v3/server/alerts', [
                'event_id' => $eventId,
                'type' => 'player.connection_flagged',
                'detector' => 'watchdog.connection_flagged',
                'severity' => 'high',
                'occurred_at' => '2026-12-03T16:30:00Z',
                'title' => 'Flagged player connected',
                'description' => 'A flagged player connected to the server.',
                'deduplication_key' => "flagged-connection:$eventId",
                'evidence' => [
                    'connection_flagged' => true,
                    'findings' => [],
                ],
                'player' => [
                    'uuid' => '123e4567-e89b-12d3-a456-426614174000',
                    'name' => 'ExamplePlayer',
                ],
            ])
            ->assertAccepted()
            ->assertJson(['status' => 'accepted']);
    }

    foreach (Queue::pushed(ProcessSecurityAlertJob::class) as $job) {
        $job->handle(app(ServerEventIdempotency::class), app(SecurityAlertService::class));
    }

    $this->assertDatabaseCount('security_alerts', 2);
    expect(SecurityAlert::query()->orderBy('created_at')->pluck('type')->all())
        ->toBe(['player.connection_flagged', 'player.connection_flagged']);
});
