<?php

use App\Domains\ItemContentModeration\Data\ItemContentScanStatus;
use App\Domains\ItemContentModeration\Jobs\PruneExpiredItemContentData;
use App\Domains\ItemContentModeration\Jobs\ScanItemContentAuditJob;
use App\Domains\ItemContentModeration\Services\ItemContentModerationService;
use App\Domains\SecurityAlerts\Data\SecurityAlertSeverity;
use App\Domains\SecurityAlerts\Data\SecurityAlertStatus;
use App\Domains\SecurityAlerts\Notifications\SecurityAlertCreatedNotification;
use App\Domains\SecurityAlerts\Services\SecurityAlertService;
use App\Models\ItemContentAudit;
use App\Models\ItemContentVersion;
use App\Models\SecurityAlert;
use App\Models\ServerToken;
use Blaspsoft\Blasp\Core\Result;
use Blaspsoft\Blasp\Facades\Blasp;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

function itemContentAuditPayload(array $overrides = []): array
{
    return array_replace([
        'event_id' => (string) Str::uuid(),
        'occurred_at' => '2026-12-01T00:00:00.123456789Z',
        'player' => [
            'uuid' => '123e4567-e89b-12d3-a456-426614174000',
            'name' => 'ExamplePlayer',
        ],
        'content_type' => 'book',
        'content' => 'Original item text',
        'metadata' => [
            'page_count' => 1,
            'title' => 'Field notes',
            'author' => 'ExamplePlayer',
        ],
    ], $overrides);
}

/**
 * @param  array<string, string>  $contentToSeverity
 */
function fakeBlaspDetections(array $contentToSeverity): void
{
    $responses = [];
    foreach ($contentToSeverity as $content => $severity) {
        $responses[$content] = Result::fromArray([
            'original' => $content,
            'clean' => $content,
            'score' => 10,
            'words' => [[
                'text' => 'profanity',
                'base' => 'profanity',
                'severity' => $severity,
                'position' => 0,
                'length' => 9,
                'language' => 'english',
            ]],
        ]);
    }

    Blasp::fake($responses);
}

it('requires server-token authentication and rejects unsupported request fields', function () {
    Queue::fake([ScanItemContentAuditJob::class]);
    $payload = itemContentAuditPayload();

    $this->postJson('http://api.localhost/v3/server/audit/item-content', $payload)
        ->assertUnauthorized();

    $this->withServerToken()
        ->postJson('http://api.localhost/v3/server/audit/item-content', [
            ...$payload,
            'server_id' => 1,
        ])
        ->assertUnprocessable()
        ->assertInvalid(['payload']);

    $this->withServerToken()
        ->postJson('http://api.localhost/v3/server/audit/item-content', [
            ...$payload,
            'player' => [...$payload['player'], 'role' => 'operator'],
        ])
        ->assertUnprocessable()
        ->assertInvalid(['player']);

    $this->withServerToken()
        ->postJson('http://api.localhost/v3/server/audit/item-content', [
            ...$payload,
            'player' => ['uuid' => $payload['player']['uuid']],
        ])
        ->assertUnprocessable()
        ->assertInvalid(['player.name']);

    $this->withServerToken()
        ->postJson('http://api.localhost/v3/server/audit/item-content', [
            ...$payload,
            'content_type' => 'map',
        ])
        ->assertUnprocessable()
        ->assertInvalid(['content_type']);

    $this->withServerToken()
        ->postJson('http://api.localhost/v3/server/audit/item-content', array_diff_key($payload, ['content' => true]))
        ->assertUnprocessable()
        ->assertInvalid(['content']);

    $this->withServerToken()
        ->postJson('http://api.localhost/v3/server/audit/item-content', [
            ...$payload,
            'metadata' => ['page_count' => 1, 'unexpected' => 'value'],
        ])
        ->assertUnprocessable()
        ->assertInvalid(['metadata']);

    $this->withServerToken()
        ->postJson('http://api.localhost/v3/server/audit/item-content', [
            ...$payload,
            'metadata' => ['page_count' => '1'],
        ])
        ->assertUnprocessable()
        ->assertInvalid(['metadata.page_count']);

    $this->withServerToken()
        ->postJson('http://api.localhost/v3/server/audit/item-content', [
            ...$payload,
            'metadata' => ['page_count'],
        ])
        ->assertUnprocessable()
        ->assertInvalid(['metadata']);

    $this->withServerToken()
        ->postJson(
            'http://api.localhost/v3/server/audit/item-content?content=raw-content-sentinel',
            $payload,
        )
        ->assertUnprocessable()
        ->assertInvalid(['payload']);

    Queue::assertNothingPushed();
    $this->assertDatabaseCount('item_content_audits', 0);
});

it('rejects invalid identifiers, timestamps, and oversized raw content', function () {
    Queue::fake([ScanItemContentAuditJob::class]);

    $this->withServerToken()
        ->postJson('http://api.localhost/v3/server/audit/item-content', itemContentAuditPayload([
            'event_id' => 'not-a-uuid',
            'occurred_at' => '2026-12-01T00:00:00-05:00',
        ]))
        ->assertUnprocessable()
        ->assertInvalid(['event_id', 'occurred_at']);

    $this->withServerToken()
        ->postJson('http://api.localhost/v3/server/audit/item-content', itemContentAuditPayload([
            'content' => str_repeat('x', 32769),
        ]))
        ->assertUnprocessable()
        ->assertInvalid(['content']);

    $this->withServerToken()
        ->postJson('http://api.localhost/v3/server/audit/item-content', [
            ...itemContentAuditPayload(),
            'unexpected' => str_repeat('x', 50 * 1024),
        ])
        ->assertUnprocessable()
        ->assertInvalid(['payload']);

    Queue::assertNothingPushed();
    $this->assertDatabaseCount('item_content_audits', 0);
});

it('accepts cleared content and persists the item type and validated metadata', function () {
    Queue::fake([ScanItemContentAuditJob::class]);
    $payload = itemContentAuditPayload([
        'content_type' => 'sign',
        'content' => '',
        'metadata' => [
            'world_uuid' => '123e4567-e89b-12d3-a456-426614174000',
            'x' => 10,
            'y' => 64,
            'z' => -5,
        ],
    ]);

    $this->withServerToken()
        ->postJson('http://api.localhost/v3/server/audit/item-content', $payload)
        ->assertAccepted();

    $audit = ItemContentAudit::query()->sole();
    expect($audit->contentVersion->content)->toBe('');
    expect($audit->contentVersion->content_type->value)->toBe('sign');
    expect($audit->metadata)->toBe($payload['metadata']);
    expect($audit->contentVersion->scan_status)->toBe(ItemContentScanStatus::PENDING);

    $renamePayload = itemContentAuditPayload([
        'content_type' => 'item_rename',
        'content' => 'New display name',
        'metadata' => [
            'item_type' => 'DIAMOND_SWORD',
            'quantity' => 1,
        ],
    ]);

    $this->withServerToken()
        ->postJson('http://api.localhost/v3/server/audit/item-content', $renamePayload)
        ->assertAccepted();

    $renameAudit = ItemContentAudit::query()
        ->where('event_id', $renamePayload['event_id'])
        ->sole();
    expect($renameAudit->contentVersion->content_type->value)->toBe('item_rename');
    expect($renameAudit->metadata)->toBe($renamePayload['metadata']);
    $this->assertDatabaseCount('item_content_audits', 2);
});

it('accepts a large book within the configured request and content limits', function () {
    Queue::fake([ScanItemContentAuditJob::class]);
    $content = str_repeat(str_repeat('a', 250)."\n", 100);
    $payload = itemContentAuditPayload([
        'content' => $content,
        'metadata' => [
            'page_count' => 100,
            'title' => 'Long book',
            'author' => 'ExamplePlayer',
        ],
    ]);

    $this->withServerToken()
        ->postJson('http://api.localhost/v3/server/audit/item-content', $payload)
        ->assertAccepted();

    expect(mb_strlen($content, 'UTF-8'))->toBeGreaterThan(8192);
    expect(ItemContentAudit::query()->sole()->contentVersion->content)->toBe($content);
    expect(ItemContentAudit::query()->sole()->metadata['page_count'])->toBe(100);
});

it('stores exact Unicode content before queuing the scan and omits it from receipt payloads', function () {
    Queue::fake([ScanItemContentAuditJob::class]);
    $serverToken = ServerToken::factory()->create();
    $payload = itemContentAuditPayload([
        'content' => "  Café ✨\nraw-content-sentinel  ",
    ]);

    $this->withServerToken($serverToken)
        ->postJson('http://api.localhost/v3/server/audit/item-content', $payload)
        ->assertAccepted()
        ->assertJson(['status' => 'accepted']);

    $audit = ItemContentAudit::query()->sole();
    expect($audit->contentVersion->content)->toBe($payload['content']);
    expect($audit->contentVersion->content_hash)->toBe(hash('sha256', $payload['content']));
    expect($audit->occurred_at->format('Y-m-d\TH:i:s.u\Z'))->toBe('2026-12-01T00:00:00.123456Z');

    $queuedJob = Queue::pushed(ScanItemContentAuditJob::class)->sole();
    expect($queuedJob->auditId)->toBe($audit->id);

    $receiptPayload = DB::table('server_event_receipts')
        ->where('server_id', $serverToken->server_id)
        ->where('event_id', $payload['event_id'])
        ->value('processing_payload');
    expect($receiptPayload)->toBe(json_encode(['audit_id' => $audit->id], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    expect($receiptPayload)->not->toContain($payload['content']);
});

it('replays the same event once and rejects changed content for its event ID', function () {
    Queue::fake([ScanItemContentAuditJob::class]);
    $serverToken = ServerToken::factory()->create();
    $payload = itemContentAuditPayload();

    $this->withServerToken($serverToken)
        ->postJson('http://api.localhost/v3/server/audit/item-content', $payload)
        ->assertAccepted();

    $this->withServerToken($serverToken)
        ->postJson('http://api.localhost/v3/server/audit/item-content', $payload)
        ->assertAccepted()
        ->assertHeader('X-Server-Event-Processing', 'true');

    $this->withServerToken($serverToken)
        ->postJson('http://api.localhost/v3/server/audit/item-content', [
            ...$payload,
            'content' => 'Changed text',
        ])
        ->assertConflict();

    Queue::assertPushed(ScanItemContentAuditJob::class, 1);
    $this->assertDatabaseCount('item_content_audits', 1);
    $this->assertDatabaseCount('item_content_versions', 1);
    expect(DB::table('item_content_versions')->value('occurrence_count'))->toBe(1);
});

it('stores identical content once while retaining each player event and separates distinct content', function () {
    Queue::fake([ScanItemContentAuditJob::class]);
    $serverToken = ServerToken::factory()->create();
    $first = itemContentAuditPayload(['content' => "  Café ✨\noriginal  "]);
    $samePlayer = itemContentAuditPayload([
        'player' => $first['player'],
        'content' => $first['content'],
    ]);
    $differentPlayer = itemContentAuditPayload([
        'player' => [
            'uuid' => '123e4567-e89b-12d3-a456-426614174001',
            'name' => 'AnotherPlayer',
        ],
        'content' => $first['content'],
    ]);
    $differentContent = itemContentAuditPayload(['content' => 'different original text']);

    foreach ([$first, $samePlayer, $differentPlayer, $differentContent] as $payload) {
        $this->withServerToken($serverToken)
            ->postJson('http://api.localhost/v3/server/audit/item-content', $payload)
            ->assertAccepted();
    }

    $versions = DB::table('item_content_versions')->orderBy('content_hash')->get();
    expect($versions)->toHaveCount(2);
    expect($versions->firstWhere('content_hash', hash('sha256', $first['content']))->content)
        ->toBe($first['content']);
    expect($versions->firstWhere('content_hash', hash('sha256', $first['content']))->occurrence_count)
        ->toBe(3);
    expect(ItemContentAudit::query()->count())->toBe(4);
    expect(ItemContentAudit::query()->where('player_uuid', '123e4567-e89b-12d3-a456-426614174001')->exists())
        ->toBeTrue();
});

it('preserves audit records as append-only', function () {
    Queue::fake([ScanItemContentAuditJob::class]);
    $serverToken = ServerToken::factory()->create();
    $this->withServerToken($serverToken)
        ->postJson('http://api.localhost/v3/server/audit/item-content', itemContentAuditPayload())
        ->assertAccepted();

    $audit = ItemContentAudit::query()->sole();

    expect(fn () => $audit->update(['player_name' => 'Edited name']))
        ->toThrow(LogicException::class, 'Original item content audit data is immutable.');
    expect(fn () => $audit->contentVersion->update(['content' => 'Edited text']))
        ->toThrow(LogicException::class, 'The content body does not match its stored fingerprint.');
    expect(fn () => $audit->delete())
        ->toThrow(LogicException::class, 'Item content audit records are append-only.');

    $this->assertDatabaseHas('item_content_audits', [
        'id' => $audit->id,
        'content_version_id' => $audit->content_version_id,
    ]);
    $this->assertDatabaseHas('item_content_versions', [
        'id' => $audit->content_version_id,
        'content' => 'Original item text',
    ]);
});

it('creates concise structured alerts and only notifies Discord for high or critical matches', function (
    string $blaspSeverity,
    string $severity,
    int $notificationCount,
) {
    Queue::fake([ScanItemContentAuditJob::class]);
    Notification::fake();
    config(['discord.webhook_security_alert_channel' => 'https://discord.example.test/security-alerts']);
    $payload = itemContentAuditPayload([
        'content' => 'Public line: café ☕; do not copy this content into an alert.',
    ]);
    fakeBlaspDetections([$payload['content'] => $blaspSeverity]);

    $this->withServerToken()
        ->postJson('http://api.localhost/v3/server/audit/item-content', $payload)
        ->assertAccepted();

    $job = Queue::pushed(ScanItemContentAuditJob::class)->sole();
    $job->handle(app(ItemContentModerationService::class), app(SecurityAlertService::class));

    $alert = SecurityAlert::query()->sole();
    expect($alert->severity)->toBe(SecurityAlertSeverity::from($severity));
    expect($alert->type)->toBe('minecraft.content_moderation');
    expect($alert->description)->toBe('Item content matched 1 moderation rule(s).');
    expect(ItemContentAudit::query()->sole()->contentVersion->scan_status)->toBe(ItemContentScanStatus::FLAGGED);
    expect(ItemContentAudit::query()->sole()->contentVersion->severity)->toBe(SecurityAlertSeverity::from($severity));
    expect($alert->evidence['findings'])->toBe([[
        'rule_identifier' => 'blasp.profanity',
        'category' => 'profanity',
        'severity' => $severity,
        'match_count' => 1,
    ]]);
    expect($alert->description)->not->toContain($payload['content']);
    expect(json_encode($alert->evidence, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE))
        ->not->toContain($payload['content']);
    Notification::assertSentToTimes($alert, SecurityAlertCreatedNotification::class, $notificationCount);
})->with([
    'mild severity' => ['mild', 'low', 0],
    'moderate severity' => ['moderate', 'medium', 0],
    'high severity' => ['high', 'high', 1],
    'extreme severity' => ['extreme', 'critical', 1],
]);

it('uses Blasp English profanity detection and maps its severity to the alert', function (
    string $content,
    string $severity,
) {
    Queue::fake([ScanItemContentAuditJob::class]);
    Notification::fake();
    config(['discord.webhook_security_alert_channel' => 'https://discord.example.test/security-alerts']);

    $this->withServerToken()
        ->postJson('http://api.localhost/v3/server/audit/item-content', itemContentAuditPayload([
            'content' => $content,
        ]))
        ->assertAccepted();

    Queue::pushed(ScanItemContentAuditJob::class)
        ->sole()
        ->handle(app(ItemContentModerationService::class), app(SecurityAlertService::class));

    $audit = ItemContentAudit::query()->sole();
    expect($audit->contentVersion->scan_status)->toBe(ItemContentScanStatus::FLAGGED);
    expect($audit->contentVersion->severity)->toBe(SecurityAlertSeverity::from($severity));
    expect($audit->contentVersion->findings)->toBe([[
        'rule_identifier' => 'blasp.profanity',
        'category' => 'profanity',
        'severity' => $severity,
        'match_count' => 1,
    ]]);
    expect(SecurityAlert::query()->sole()->type)->toBe('minecraft.content_moderation');
})->with([
    'mild profanity' => ['damn', 'low'],
    'punctuation-obfuscated profanity' => ['f.u.c.k', 'high'],
    'strong profanity' => ['shithead', 'high'],
]);

it('does not flag non-profanity abuse, hate speech, or threats', function (string $content) {
    expect(app(ItemContentModerationService::class)->scan($content))->toBe([]);
})->with([
    'personal abuse' => ['Nobody wants you here.'],
    'self-harm encouragement' => ['You should kill yourself.'],
    'targeted hate' => ['Kill all immigrants.'],
    'violent threat' => ['I will kill you.'],
]);

it('groups identical server content and category fingerprints instead of event IDs', function () {
    Queue::fake([ScanItemContentAuditJob::class]);
    Notification::fake();
    config(['discord.webhook_security_alert_channel' => 'https://discord.example.test/security-alerts']);
    $first = itemContentAuditPayload(['content' => 'A trigger phrase']);
    $same = itemContentAuditPayload([
        'player' => $first['player'],
        'content' => 'A trigger phrase',
    ]);
    $differentContent = itemContentAuditPayload([
        'player' => $first['player'],
        'content' => 'A trigger phrase today',
    ]);
    $differentPlayer = itemContentAuditPayload([
        'player' => [
            'uuid' => '123e4567-e89b-12d3-a456-426614174001',
            'name' => 'DifferentPlayer',
        ],
        'content' => 'A trigger phrase',
    ]);
    fakeBlaspDetections([
        $first['content'] => 'high',
        $differentContent['content'] => 'high',
    ]);
    $serverToken = ServerToken::factory()->create();
    foreach ([$first, $same, $differentContent, $differentPlayer] as $payload) {
        $this->withServerToken($serverToken)
            ->postJson('http://api.localhost/v3/server/audit/item-content', $payload)
            ->assertAccepted();
    }

    foreach (Queue::pushed(ScanItemContentAuditJob::class) as $job) {
        $job->handle(app(ItemContentModerationService::class), app(SecurityAlertService::class));
    }

    $alerts = SecurityAlert::query()->orderBy('created_at')->get();
    expect($alerts)->toHaveCount(2);
    expect($alerts->pluck('occurrence_count')->sort()->values()->all())->toBe([1, 3]);
    expect($alerts->pluck('deduplication_key')->every(
        fn (string $key): bool => ! str_contains($key, $first['content']),
    ))->toBeTrue();
    foreach ($alerts as $alert) {
        Notification::assertSentToTimes($alert, SecurityAlertCreatedNotification::class, 1);
    }
});

it('reuses a completed flagged scan for new events and groups their alert occurrence', function () {
    Queue::fake([ScanItemContentAuditJob::class]);
    Notification::fake();
    config(['discord.webhook_security_alert_channel' => 'https://discord.example.test/security-alerts']);

    $first = itemContentAuditPayload(['content' => 'A trigger phrase']);
    fakeBlaspDetections([$first['content'] => 'high']);
    $serverToken = ServerToken::factory()->create();
    $this->withServerToken($serverToken)
        ->postJson('http://api.localhost/v3/server/audit/item-content', $first)
        ->assertAccepted();
    Queue::pushed(ScanItemContentAuditJob::class)
        ->sole()
        ->handle(app(ItemContentModerationService::class), app(SecurityAlertService::class));

    $second = itemContentAuditPayload(['content' => $first['content']]);
    $this->withServerToken($serverToken)
        ->postJson('http://api.localhost/v3/server/audit/item-content', $second)
        ->assertAccepted();

    $scanner = Mockery::mock(ItemContentModerationService::class);
    $scanner->shouldNotReceive('scan');
    Queue::pushed(ScanItemContentAuditJob::class)
        ->last()
        ->handle($scanner, app(SecurityAlertService::class));

    expect(DB::table('item_content_versions')->count())->toBe(1);
    expect(ItemContentAudit::query()->count())->toBe(2);
    expect(SecurityAlert::query()->sole()->occurrence_count)->toBe(2);
    expect(ItemContentAudit::query()->orderBy('created_at')->get()->pluck('security_alert_id')->unique())
        ->toHaveCount(1);
    Notification::assertSentToTimes(
        SecurityAlert::query()->sole(),
        SecurityAlertCreatedNotification::class,
        1,
    );
});

it('does not rescan audits that are already clean or flagged', function (
    string $content,
    ItemContentScanStatus $expectedStatus,
    int $expectedAlertCount,
) {
    Queue::fake([ScanItemContentAuditJob::class]);
    Notification::fake();
    config(['discord.webhook_security_alert_channel' => 'https://discord.example.test/security-alerts']);
    fakeBlaspDetections(['A trigger phrase' => 'high']);
    $this->withServerToken()
        ->postJson('http://api.localhost/v3/server/audit/item-content', itemContentAuditPayload([
            'content' => $content,
        ]))
        ->assertAccepted();

    $job = Queue::pushed(ScanItemContentAuditJob::class)->sole();
    $job->handle(app(ItemContentModerationService::class), app(SecurityAlertService::class));

    $audit = ItemContentAudit::query()->sole();
    expect($audit->contentVersion->scan_status)->toBe($expectedStatus);

    $scanner = Mockery::mock(ItemContentModerationService::class);
    $scanner->shouldNotReceive('scan');
    $securityAlerts = Mockery::mock(SecurityAlertService::class);
    $securityAlerts->shouldNotReceive('createOrGroup');
    $job->handle($scanner, $securityAlerts);

    expect($audit->fresh()->contentVersion->scan_status)->toBe($expectedStatus);
    expect(SecurityAlert::query()->count())->toBe($expectedAlertCount);
    if ($expectedAlertCount === 1) {
        expect(SecurityAlert::query()->sole()->occurrence_count)->toBe(1);
    }
})->with([
    'clean audit' => ['Safe local text', ItemContentScanStatus::CLEAN, 0],
    'flagged audit' => ['A trigger phrase', ItemContentScanStatus::FLAGGED, 1],
]);

it('returns no findings for clean English content', function () {
    expect(app(ItemContentModerationService::class)->scan('A calm place to build and share.'))
        ->toBe([]);
});

it('does not create an alert when Blasp finds no profanity', function () {
    Queue::fake([ScanItemContentAuditJob::class]);
    $payload = itemContentAuditPayload(['content' => 'Safe local text']);

    $this->withServerToken()
        ->postJson('http://api.localhost/v3/server/audit/item-content', $payload)
        ->assertAccepted();

    Queue::pushed(ScanItemContentAuditJob::class)
        ->sole()
        ->handle(app(ItemContentModerationService::class), app(SecurityAlertService::class));

    $this->assertDatabaseCount('security_alerts', 0);
    expect(ItemContentAudit::query()->sole()->contentVersion->scan_status)->toBe(ItemContentScanStatus::CLEAN);
    expect(ItemContentAudit::query()->sole()->contentVersion->findings)->toBe([]);
    expect(ItemContentAudit::query()->sole()->contentVersion->severity)->toBeNull();
});

it('retains the original content and marks a failed scan for retry', function () {
    Queue::fake([ScanItemContentAuditJob::class]);
    Log::spy();
    $payload = itemContentAuditPayload([
        'content' => 'Sensitive original text',
    ]);

    $this->withServerToken()
        ->postJson('http://api.localhost/v3/server/audit/item-content', $payload)
        ->assertAccepted();

    $audit = ItemContentAudit::query()->sole();
    $job = Queue::pushed(ScanItemContentAuditJob::class)->sole();
    $failure = new RuntimeException($payload['content']);
    $scanner = Mockery::mock(ItemContentModerationService::class);
    $scanner->shouldReceive('scan')
        ->once()
        ->with($payload['content'])
        ->andThrow($failure);

    expect(fn () => $job->handle($scanner, app(SecurityAlertService::class)))
        ->toThrow(RuntimeException::class, $payload['content']);

    expect($audit->fresh()->contentVersion->content)->toBe($payload['content']);
    expect($audit->fresh()->contentVersion->scan_status)->toBe(ItemContentScanStatus::FAILED);
    expect($audit->fresh()->contentVersion->findings)->toBe([]);
    expect($audit->fresh()->contentVersion->severity)->toBeNull();

    $job->failed($failure);
    Log::shouldHaveReceived('error')->with(
        'Item content moderation scan exhausted its retries.',
        Mockery::on(fn (array $context): bool => $context === [
            'audit_id' => $audit->id,
            'exception_class' => RuntimeException::class,
        ]),
    )->once();

    $retryScanner = Mockery::mock(ItemContentModerationService::class);
    $retryScanner->shouldReceive('scan')
        ->once()
        ->with($payload['content'])
        ->andReturn([]);
    $securityAlerts = Mockery::mock(SecurityAlertService::class);
    $securityAlerts->shouldNotReceive('createOrGroup');
    $job->handle($retryScanner, $securityAlerts);

    expect($audit->fresh()->contentVersion->content)->toBe($payload['content']);
    expect($audit->fresh()->contentVersion->scan_status)->toBe(ItemContentScanStatus::CLEAN);
});

it('accepts the shared item-content request contract fixture', function () {
    Queue::fake([ScanItemContentAuditJob::class]);
    $fixture = json_decode(
        file_get_contents(base_path('tests/Fixtures/item-content-audit-payload-contract.json')),
        true,
        16,
        JSON_THROW_ON_ERROR,
    );

    $this->withServerToken()
        ->postJson('http://api.localhost/v3/server/audit/item-content', $fixture)
        ->assertAccepted()
        ->assertJson(['status' => 'accepted']);

    $this->assertDatabaseHas('item_content_audits', [
        'event_id' => $fixture['event_id'],
        'object_type' => $fixture['content_type'],
    ]);

    $audit = ItemContentAudit::query()->sole();
    expect($audit->metadata)->toBe($fixture['metadata']);
    expect($audit->contentVersion->content)->toBe($fixture['content']);
});

it('expires clean content bodies without removing recent event metadata and can be retried', function () {
    Queue::fake([ScanItemContentAuditJob::class]);
    config([
        'item_content_moderation.retention.clean_content_days' => 0,
        'item_content_moderation.retention.clean_audit_event_days' => 90,
    ]);

    $this->withServerToken()
        ->postJson('http://api.localhost/v3/server/audit/item-content', itemContentAuditPayload([
            'content' => 'Safe text that will expire',
        ]))
        ->assertAccepted();

    $audit = ItemContentAudit::query()->sole();
    Queue::pushed(ScanItemContentAuditJob::class)
        ->sole()
        ->handle(app(ItemContentModerationService::class), app(SecurityAlertService::class));
    $this->travel(1)->minute();

    DB::table('item_content_audits')
        ->where('id', $audit->id)
        ->update(['created_at' => now()->subDays(89)]);

    $cleanup = new PruneExpiredItemContentData;
    $cleanup->handle();
    $cleanup->handle();

    $version = $audit->fresh()->contentVersion;
    expect($version->content)->toBeNull();
    expect($version->body_expired_at)->not->toBeNull();
    expect(ItemContentAudit::query()->whereKey($audit->id)->exists())->toBeTrue();

    DB::table('item_content_audits')
        ->where('id', $audit->id)
        ->update(['created_at' => now()->subDays(91)]);
    $cleanup->handle();

    expect(ItemContentAudit::query()->whereKey($audit->id)->exists())->toBeFalse();
    expect($version->fresh()->occurrence_count)->toBe(1);
});

it('retains unresolved high-severity content and its events until moderation is resolved', function () {
    Queue::fake([ScanItemContentAuditJob::class]);
    Notification::fake();
    config([
        'discord.webhook_security_alert_channel' => 'https://discord.example.test/security-alerts',
        'item_content_moderation.retention.flagged_content_days' => 0,
        'item_content_moderation.retention.flagged_audit_event_days' => 0,
    ]);
    fakeBlaspDetections(['A trigger phrase' => 'high']);

    $this->withServerToken()
        ->postJson('http://api.localhost/v3/server/audit/item-content', itemContentAuditPayload([
            'content' => 'A trigger phrase',
        ]))
        ->assertAccepted();

    $audit = ItemContentAudit::query()->sole();
    $contentVersionId = $audit->content_version_id;
    DB::table('item_content_audits')
        ->where('id', $audit->id)
        ->update(['created_at' => now()->subDays(200)]);
    Queue::pushed(ScanItemContentAuditJob::class)
        ->sole()
        ->handle(app(ItemContentModerationService::class), app(SecurityAlertService::class));

    $cleanup = new PruneExpiredItemContentData;
    $cleanup->handle();
    expect($audit->fresh()->contentVersion->content)->toBe('A trigger phrase');
    expect(ItemContentAudit::query()->whereKey($audit->id)->exists())->toBeTrue();
    expect(fn () => $audit->fresh()->contentVersion->update([
        'scan_status' => ItemContentScanStatus::CLEAN,
        'findings' => [],
        'severity' => null,
    ]))->toThrow(LogicException::class, 'A completed item content scan result is immutable.');

    $alert = SecurityAlert::query()->sole();
    $alert->forceFill([
        'status' => SecurityAlertStatus::CLOSED,
        'active_deduplication_key' => null,
    ])->save();
    $this->travel(1)->minute();
    $cleanup->handle();
    $cleanup->handle();

    $version = ItemContentVersion::query()->findOrFail($contentVersionId);
    expect($version->content)->toBeNull();
    expect(ItemContentAudit::query()->whereKey($audit->id)->exists())->toBeFalse();
    expect(SecurityAlert::query()->whereKey($alert->id)->exists())->toBeTrue();
    expect($version->findings)->not->toBe([]);
});

it('reports retained audit and deduplication metrics', function () {
    Queue::fake([ScanItemContentAuditJob::class]);
    $serverToken = ServerToken::factory()->create();
    $payload = itemContentAuditPayload(['content' => 'same content']);

    foreach ([$payload, itemContentAuditPayload([
        'content' => $payload['content'],
    ])] as $event) {
        $this->withServerToken($serverToken)
            ->postJson('http://api.localhost/v3/server/audit/item-content', $event)
            ->assertAccepted();
    }

    Artisan::call('item-content-audits:metrics');
    $output = Artisan::output();

    expect($output)->toContain('Total audit events received')
        ->and($output)->toContain('2')
        ->and($output)->toContain('Deduplication ratio')
        ->and($output)->toContain('50.00%');
});
