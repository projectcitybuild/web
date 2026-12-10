<?php

use App\Core\Data\JobQueue;
use App\Domains\SecurityAlerts\Jobs\ProcessSecurityAlertJob;
use App\Domains\SecurityAlerts\Services\SecurityAlertService;
use App\Domains\ServerEvents\Services\ServerEventIdempotency;
use App\Models\SecurityAlert;
use App\Models\ServerToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

function securityAlertPayload(array $overrides = []): array
{
    return array_replace([
        'event_id' => (string) Str::uuid(),
        'type' => 'inventory.invalid_item',
        'detector' => 'watchdog.invalid_item',
        'severity' => 'high',
        'occurred_at' => '2026-12-02T16:30:00Z',
        'title' => 'Invalid item detected',
        'description' => 'A disallowed item was found in the player inventory.',
        'deduplication_key' => 'invalid-item:player-123',
        'evidence' => [
            'findings' => [[
                'rule_identifier' => 'item.invalid',
                'item_metadata' => ['material' => 'example:illegal_item', 'amount' => 1],
                'location' => ['world' => 'survival', 'x' => 10, 'y' => 64, 'z' => -5],
            ]],
        ],
        'player' => [
            'uuid' => '123e4567-e89b-12d3-a456-426614174000',
            'name' => 'ExamplePlayer',
        ],
    ], $overrides);
}

it('requires the existing server-token authentication and validates bounded alert payloads', function () {
    Queue::fake([ProcessSecurityAlertJob::class]);

    $this->postJson('http://api.localhost/v3/server/alerts', securityAlertPayload())
        ->assertUnauthorized();

    $invalidPayload = securityAlertPayload([
        'event_id' => 'not-a-uuid',
        'severity' => 'urgent',
        'occurred_at' => '2026-12-02T16:30:00-05:00',
        'evidence' => ['a' => ['b' => ['c' => ['d' => ['e' => ['f' => 'too deep']]]]]],
        'player' => ['uuid' => 'invalid'],
        'server_id' => 1,
    ]);

    $this->withServerToken()
        ->postJson('http://api.localhost/v3/server/alerts', $invalidPayload)
        ->assertUnprocessable()
        ->assertInvalid(['event_id', 'severity', 'occurred_at', 'evidence', 'player.uuid', 'payload']);

    $this->withServerToken()
        ->postJson('http://api.localhost/v3/server/alerts', securityAlertPayload([
            'evidence' => [['rule_identifier' => 'item.invalid']],
        ]))
        ->assertUnprocessable()
        ->assertInvalid(['evidence']);

    Queue::assertNothingPushed();
});

it('accepts UTC timestamps with up to nine fractional digits', function () {
    Queue::fake([ProcessSecurityAlertJob::class]);

    foreach ([
        '2026-12-02T16:30:00Z',
        '2026-12-02T16:30:00.123Z',
        '2026-12-02T16:30:00.123456Z',
        '2026-12-02T16:30:00.123456789Z',
    ] as $occurredAt) {
        $this->withServerToken()
            ->postJson('http://api.localhost/v3/server/alerts', securityAlertPayload([
                'occurred_at' => $occurredAt,
            ]))
            ->assertAccepted();
    }

    $this->withServerToken()
        ->postJson('http://api.localhost/v3/server/alerts', securityAlertPayload([
            'occurred_at' => '2026-12-02T16:30:00.1234567890Z',
        ]))
        ->assertUnprocessable()
        ->assertInvalid(['occurred_at']);

    Queue::assertPushed(ProcessSecurityAlertJob::class, 4);
});

it('accepts the mirrored PCBridge contract fixture', function () {
    Queue::fake([ProcessSecurityAlertJob::class]);

    $fixtureJson = file_get_contents(base_path('tests/Fixtures/security-alert-payload-contract.json'));
    if (! is_string($fixtureJson)) {
        throw new RuntimeException('Could not read the PCBridge security alert contract fixture.');
    }

    $fixture = json_decode($fixtureJson, false, 32, JSON_THROW_ON_ERROR);
    expect($fixture->occurred_at)->toBe('2026-12-01T00:00:00.123456789Z');
    expect($fixture->evidence)->toBeObject();
    expect($fixture->evidence->findings)->toBeArray();
    expect(property_exists($fixture, 'server_id'))->toBeFalse();

    $this->withServerToken()
        ->postJson(
            'http://api.localhost/v3/server/alerts',
            json_decode($fixtureJson, true, 32, JSON_THROW_ON_ERROR),
        )
        ->assertAccepted()
        ->assertJson(['status' => 'accepted']);
});

it('enforces the evidence and complete request byte limits', function () {
    Queue::fake([ProcessSecurityAlertJob::class]);

    $maxEvidenceBytes = 32 * 1024;
    $emptyEvidenceBytes = strlen(json_encode(
        ['findings' => [], 'details' => ''],
        JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
    ));

    $this->withServerToken()
        ->postJson('http://api.localhost/v3/server/alerts', securityAlertPayload([
            'evidence' => [
                'findings' => [],
                'details' => str_repeat('x', $maxEvidenceBytes - $emptyEvidenceBytes),
            ],
        ]))
        ->assertAccepted();

    $this->withServerToken()
        ->postJson('http://api.localhost/v3/server/alerts', securityAlertPayload([
            'evidence' => [
                'findings' => [],
                'details' => str_repeat('x', $maxEvidenceBytes - $emptyEvidenceBytes + 1),
            ],
        ]))
        ->assertUnprocessable()
        ->assertInvalid(['evidence']);

    $unicodePayload = securityAlertPayload([
        'evidence' => [
            'findings' => [],
            'details' => str_repeat('界', 11_000),
        ],
    ]);
    $unicodeBody = json_encode(
        $unicodePayload,
        JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
    );
    $serverToken = ServerToken::factory()->create();
    $serverHeaders = [
        'HTTP_ACCEPT' => 'application/json',
        'CONTENT_TYPE' => 'application/json',
        'HTTP_AUTHORIZATION' => 'Bearer '.$serverToken->token,
    ];

    $this->call(
        'POST',
        'http://api.localhost/v3/server/alerts',
        [],
        [],
        [],
        $serverHeaders,
        $unicodeBody,
    )
        ->assertUnprocessable()
        ->assertInvalid(['evidence']);

    $maxRequestBytes = 48 * 1024;
    $requestBody = json_encode(securityAlertPayload(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    $bodyAtLimit = $requestBody.str_repeat(' ', $maxRequestBytes - strlen($requestBody));

    $this->call(
        'POST',
        'http://api.localhost/v3/server/alerts',
        [],
        [],
        [],
        $serverHeaders,
        $bodyAtLimit,
    )
        ->assertAccepted();

    $this->call(
        'POST',
        'http://api.localhost/v3/server/alerts',
        [],
        [],
        [],
        $serverHeaders,
        $bodyAtLimit.' ',
    )
        ->assertUnprocessable()
        ->assertInvalid(['payload']);

    Queue::assertPushed(ProcessSecurityAlertJob::class, 2);
});

it('persists nanosecond timestamps at database microsecond precision', function () {
    Queue::fake([ProcessSecurityAlertJob::class]);
    $serverToken = ServerToken::factory()->create();
    $payload = securityAlertPayload([
        'occurred_at' => '2026-12-02T16:30:00.123456789Z',
    ]);

    $this->withServerToken($serverToken)
        ->postJson('http://api.localhost/v3/server/alerts', $payload)
        ->assertAccepted();

    Queue::pushed(ProcessSecurityAlertJob::class)
        ->sole()
        ->handle(app(ServerEventIdempotency::class), app(SecurityAlertService::class));

    expect(SecurityAlert::query()->sole()->occurred_at->format('Y-m-d\TH:i:s.u\Z'))
        ->toBe('2026-12-02T16:30:00.123456Z');
});

it('reserves and processes a valid alert once and replays its durable receipt', function () {
    Queue::fake([ProcessSecurityAlertJob::class]);
    $serverToken = ServerToken::factory()->create();
    $payload = securityAlertPayload();

    $this->withServerToken($serverToken)
        ->postJson('http://api.localhost/v3/server/alerts', $payload)
        ->assertAccepted()
        ->assertJson(['status' => 'accepted']);

    $this->withServerToken($serverToken)
        ->postJson('http://api.localhost/v3/server/alerts', $payload)
        ->assertAccepted()
        ->assertHeader('X-Server-Event-Processing', 'true');

    $job = Queue::pushed(ProcessSecurityAlertJob::class)->sole();
    expect($job->serverId)->toBe($serverToken->server_id);
    expect($job->eventId)->toBe($payload['event_id']);
    expect($job->queue)->toBe(JobQueue::CRITICAL->value);
    $job->handle(app(ServerEventIdempotency::class), app(SecurityAlertService::class));

    $this->assertDatabaseCount('security_alerts', 1);
    $this->assertDatabaseHas('server_event_receipts', [
        'server_id' => $serverToken->server_id,
        'event_type' => SecurityAlertService::EVENT_TYPE,
        'event_id' => $payload['event_id'],
        'response_status' => 200,
    ]);

    $this->withServerToken($serverToken)
        ->postJson('http://api.localhost/v3/server/alerts', $payload)
        ->assertOk()
        ->assertHeader('X-Server-Event-Replayed', 'true');
});

it('rejects reusing a reserved event ID with a different payload', function () {
    Queue::fake([ProcessSecurityAlertJob::class]);
    $serverToken = ServerToken::factory()->create();
    $payload = securityAlertPayload();

    $this->withServerToken($serverToken)
        ->postJson('http://api.localhost/v3/server/alerts', $payload)
        ->assertAccepted();

    $this->withServerToken($serverToken)
        ->postJson('http://api.localhost/v3/server/alerts', [
            ...$payload,
            'description' => 'A different description for the same event.',
        ])
        ->assertConflict();

    Queue::assertPushed(ProcessSecurityAlertJob::class, 1);
    $this->assertDatabaseCount('security_alerts', 0);
});

it('rolls back failed reserved processing and retries the same event', function () {
    $serverToken = ServerToken::factory()->create();
    $payload = securityAlertPayload();
    $eventId = $payload['event_id'];
    $alertData = array_diff_key($payload, ['event_id' => true]);
    $idempotency = app(ServerEventIdempotency::class);
    $idempotency->reserve(
        serverId: $serverToken->server_id,
        eventType: SecurityAlertService::EVENT_TYPE,
        eventId: $eventId,
        payload: $alertData,
    );
    $job = new ProcessSecurityAlertJob($serverToken->server_id, $eventId, $alertData);
    $failedService = Mockery::mock(SecurityAlertService::class);
    $failedService->shouldReceive('createOrGroup')
        ->once()
        ->andThrow(new RuntimeException('Transient storage error.'));

    try {
        $job->handle($idempotency, $failedService);
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())->toBe('Transient storage error.');
    }

    $this->assertDatabaseCount('security_alerts', 0);
    expect(DB::table('server_event_receipts')
        ->where('event_id', $eventId)
        ->whereNull('response_body')
        ->exists())->toBeTrue();

    $job->handle($idempotency, app(SecurityAlertService::class));

    $this->assertDatabaseCount('security_alerts', 1);
    expect(DB::table('server_event_receipts')
        ->where('event_id', $eventId)
        ->whereNotNull('response_body')
        ->exists())->toBeTrue();
});

it('recovers a stale reserved alert using the existing server-event receipt', function () {
    Queue::fake([ProcessSecurityAlertJob::class]);
    $serverToken = ServerToken::factory()->create();
    $payload = securityAlertPayload();
    $alertPayload = array_diff_key($payload, ['event_id' => true]);

    app(ServerEventIdempotency::class)->reserve(
        serverId: $serverToken->server_id,
        eventType: SecurityAlertService::EVENT_TYPE,
        eventId: $payload['event_id'],
        payload: $alertPayload,
    );

    DB::table('server_event_receipts')
        ->where('server_id', $serverToken->server_id)
        ->where('event_id', $payload['event_id'])
        ->update(['updated_at' => now()->subMinutes(6)]);

    $this->artisan('server-events:recover-security-alerts')->assertSuccessful();

    Queue::assertPushed(ProcessSecurityAlertJob::class, fn (ProcessSecurityAlertJob $job): bool => $job->serverId === $serverToken->server_id
        && $job->eventId === $payload['event_id']
        && $job->payload === $alertPayload
    );
});
