<?php

use App\Core\Domains\MinecraftUUID\Data\MinecraftUUID;
use App\Domains\MinecraftStats\Data\PlayerStatIncrement;
use App\Domains\MinecraftStats\Jobs\IncrementPlayerStatsBatchJob;
use App\Domains\ServerEvents\Services\ServerEventIdempotency;
use App\Models\MinecraftPlayer;
use App\Models\ServerToken;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

describe('endpoint', function () {
    beforeEach(function () {
        Queue::fake();
    });

    it('requires server token', function () {
        $this->postJson('http://api.localhost/v3/server/stats')
            ->assertUnauthorized();

        $status = $this
            ->withServerToken()
            ->postJson('http://api.localhost/v3/server/stats')
            ->status();

        expect($status)->not->toEqual(401);

        Queue::assertNothingPushed();
    });

    it('requires an event envelope', function () {
        $this->withServerToken()
            ->postJson('http://api.localhost/v3/server/stats', [
                'players' => [
                    MinecraftUUID::random()->trimmed() => ['deaths' => 1],
                ],
            ])
            ->assertInvalid(['event_id', 'event_type', 'payload']);

        Queue::assertNothingPushed();
    });

    it('throws exception for invalid Minecraft UUID', function () {
        $stats = PlayerStatIncrement::random();

        $this->withServerToken()
            ->postJson('http://api.localhost/v3/server/stats', [
                'event_id' => (string) Str::uuid(),
                'event_type' => 'minecraft.player_stats',
                'payload' => [
                    'players' => [
                        'invalid' => $stats->toArray(),
                    ],
                ],
            ])
            ->assertStatus(422)
            ->assertJson([
                'message' => 'invalid is not a valid Minecraft UUID',
                'errors' => [
                    [
                        'invalid is not a valid Minecraft UUID',
                    ],
                ],
            ]);

        Queue::assertNothingPushed();
    });

    it('dispatches stat increment job for each uuid', function () {
        $uuid1 = MinecraftUUID::random();
        $uuid2 = MinecraftUUID::random();
        $stats1 = PlayerStatIncrement::random();
        $stats2 = PlayerStatIncrement::random();

        $this->withServerToken()
            ->postJson('http://api.localhost/v3/server/stats', [
                'event_id' => (string) Str::uuid(),
                'event_type' => 'minecraft.player_stats',
                'payload' => [
                    'players' => [
                        $uuid1->trimmed() => $stats1->toArray(),
                        $uuid2->trimmed() => $stats2->toArray(),
                    ],
                ],
            ])
            ->assertOk();

        $jobs = Queue::pushed(IncrementPlayerStatsBatchJob::class);
        expect($jobs)->toHaveCount(1);
        expect($jobs[0]->increments[$uuid1->trimmed()])->toEqual($stats1);
        expect($jobs[0]->increments[$uuid2->trimmed()])->toEqual($stats2);
    });

    it('accepts and maps all newly collected statistics', function () {
        $uuid = MinecraftUUID::random();
        $increment = new PlayerStatIncrement(
            afkTime: 1,
            blocksPlaced: 2,
            blocksDestroyed: 3,
            blocksTravelled: 4,
            deaths: 5,
            mobKills: 6,
            playerKills: 7,
        );

        $this->withServerToken()
            ->postJson('http://api.localhost/v3/server/stats', [
                'event_id' => (string) Str::uuid(),
                'event_type' => 'minecraft.player_stats',
                'payload' => [
                    'players' => [
                        $uuid->trimmed() => $increment->toArray(),
                    ],
                ],
            ])
            ->assertOk();

        $job = Queue::pushed(IncrementPlayerStatsBatchJob::class)->sole();
        expect($job->increments[$uuid->trimmed()])->toEqual($increment);
    });

    it('reserves an event before dispatch and applies it only once when retried', function () {
        $uuid = MinecraftUUID::random();
        $eventId = (string) Str::uuid();
        $serverToken = ServerToken::factory()->create();
        $payload = ['players' => [$uuid->trimmed() => ['deaths' => 3]]];
        $envelope = [
            'event_id' => $eventId,
            'event_type' => 'minecraft.player_stats',
            'payload' => $payload,
        ];

        $this->withServerToken($serverToken)->postJson('http://api.localhost/v3/server/stats', $envelope)->assertOk();
        $this->withServerToken($serverToken)
            ->postJson('http://api.localhost/v3/server/stats', $envelope)
            ->assertStatus(202);
        $this->assertDatabaseHas('server_event_receipts', [
            'server_id' => $serverToken->server_id,
            'event_type' => 'minecraft.player_stats',
            'event_id' => $eventId,
        ]);

        $jobs = Queue::pushed(IncrementPlayerStatsBatchJob::class);
        expect($jobs)->toHaveCount(1);
        $jobs[0]->handle(app(ServerEventIdempotency::class));
        $jobs[0]->handle(app(ServerEventIdempotency::class));
        $this->withServerToken($serverToken)
            ->postJson('http://api.localhost/v3/server/stats', $envelope)
            ->assertOk()
            ->assertHeader('X-Server-Event-Replayed', 'true');

        expect(MinecraftPlayer::query()->where('uuid', $uuid->trimmed())->value('deaths'))->toBe(3);
        expect(DB::table('server_event_receipts')
            ->where('event_type', 'minecraft.player_stats')
            ->where('event_id', $eventId)
            ->count())->toBe(1);
    });

    it('rejects a stats event ID payload conflict synchronously', function () {
        $uuid = MinecraftUUID::random();
        $eventId = (string) Str::uuid();
        $serverToken = ServerToken::factory()->create();
        $makeEnvelope = fn (int $deaths): array => [
            'event_id' => $eventId,
            'event_type' => 'minecraft.player_stats',
            'payload' => ['players' => [$uuid->trimmed() => ['deaths' => $deaths]]],
        ];

        $this->withServerToken($serverToken)
            ->postJson('http://api.localhost/v3/server/stats', $makeEnvelope(3))
            ->assertOk();
        $this->withServerToken($serverToken)
            ->postJson('http://api.localhost/v3/server/stats', $makeEnvelope(4))
            ->assertConflict();

        $jobs = Queue::pushed(IncrementPlayerStatsBatchJob::class);
        expect($jobs)->toHaveCount(1);
        $jobs[0]->handle(app(ServerEventIdempotency::class));

        expect(MinecraftPlayer::query()->where('uuid', $uuid->trimmed())->value('deaths'))->toBe(3);
    });

    it('recovers a reserved stats event when initial queue dispatch is lost', function () {
        $uuid = MinecraftUUID::random();
        $serverToken = ServerToken::factory()->create();
        $eventId = (string) Str::uuid();
        $payload = ['players' => [$uuid->trimmed() => ['deaths' => 2]]];

        expect(app(ServerEventIdempotency::class)->reserve(
            serverId: $serverToken->server_id,
            eventType: 'minecraft.player_stats',
            eventId: $eventId,
            payload: $payload,
        ))->toBeNull();

        DB::table('server_event_receipts')
            ->where('server_id', $serverToken->server_id)
            ->where('event_id', $eventId)
            ->update(['updated_at' => now()->subMinutes(6)]);

        $this->artisan('server-events:recover-stats')->assertSuccessful();

        $job = Queue::pushed(IncrementPlayerStatsBatchJob::class)->sole();
        expect($job->increments[$uuid->trimmed()]->deaths)->toBe(2);
    });

    it('rejects negative and non-integer stat increments', function () {
        foreach (['blocks_travelled', 'deaths', 'mob_kills', 'player_kills'] as $stat) {
            foreach ([-1, 1.5] as $value) {
                $this->withServerToken()
                    ->postJson('http://api.localhost/v3/server/stats', [
                        'event_id' => (string) Str::uuid(),
                        'event_type' => 'minecraft.player_stats',
                        'payload' => [
                            'players' => [
                                MinecraftUUID::random()->trimmed() => [$stat => $value],
                            ],
                        ],
                    ])
                    ->assertUnprocessable();
            }
        }

        Queue::assertNothingPushed();
    });
});

it('dispatches one stats batch job for multiple players', function () {
    Config::set('queue.default', 'database');

    $jobInsertQueries = 0;
    DB::listen(function (QueryExecuted $query) use (&$jobInsertQueries) {
        if (str_starts_with(strtolower(trim($query->sql)), 'insert into `jobs`')) {
            $jobInsertQueries++;
        }
    });

    $uuid1 = MinecraftUUID::random();
    $uuid2 = MinecraftUUID::random();

    $this->withServerToken()
        ->postJson('http://api.localhost/v3/server/stats', [
            'event_id' => (string) Str::uuid(),
            'event_type' => 'minecraft.player_stats',
            'payload' => [
                'players' => [
                    $uuid1->trimmed() => ['afk_time' => 1],
                    $uuid2->trimmed() => ['blocks_placed' => 2],
                ],
            ],
        ])
        ->assertOk();

    expect($jobInsertQueries)->toBe(1);
    expect(DB::table('jobs')->count())->toBe(1);
});

describe('player stat increments', function () {
    it('increments present fields', function () {
        $this->freezeTime(function ($now) {
            $now->setMicroseconds(0);

            $player = MinecraftPlayer::factory()->create([
                'afk_time' => 1,
                'blocks_placed' => 2,
                'blocks_destroyed' => 3,
                'blocks_travelled' => 4,
                'deaths' => 5,
                'mob_kills' => 6,
                'player_kills' => 7,
            ]);
            IncrementPlayerStatsBatchJob::fromReservedPayload(
                serverId: ServerToken::factory()->create()->server_id,
                eventId: (string) Str::uuid(),
                payload: ['players' => [$player->uuid => [
                    'afk_time' => 1,
                    'blocks_placed' => 2,
                    'blocks_destroyed' => 3,
                    'blocks_travelled' => 4,
                    'deaths' => 5,
                    'mob_kills' => 6,
                    'player_kills' => 7,
                ]]],
            )->handle(app(ServerEventIdempotency::class));

            $player->refresh();
            expect($player->afk_time)->toEqual(2);
            expect($player->blocks_placed)->toEqual(4);
            expect($player->blocks_destroyed)->toEqual(6);
            expect($player->blocks_travelled)->toEqual(8);
            expect($player->deaths)->toEqual(10);
            expect($player->mob_kills)->toEqual(12);
            expect($player->player_kills)->toEqual(14);
            expect($player->updated_at)->toEqual($now);
        });
    });

    it('accumulates multiple updates', function () {
        $player = MinecraftPlayer::factory()->create([
            'deaths' => 2,
            'mob_kills' => 3,
            'player_kills' => 4,
        ]);
        $payload = ['players' => [$player->uuid => ['deaths' => 1, 'mob_kills' => 2, 'player_kills' => 3]]];
        $serverId = ServerToken::factory()->create()->server_id;

        IncrementPlayerStatsBatchJob::fromReservedPayload($serverId, (string) Str::uuid(), $payload)
            ->handle(app(ServerEventIdempotency::class));
        IncrementPlayerStatsBatchJob::fromReservedPayload($serverId, (string) Str::uuid(), $payload)
            ->handle(app(ServerEventIdempotency::class));

        $player->refresh();
        expect($player->deaths)->toEqual(4);
        expect($player->mob_kills)->toEqual(7);
        expect($player->player_kills)->toEqual(10);
    });

    it('does not update missing fields', function () {
        $player = MinecraftPlayer::factory()->create([
            'afk_time' => 11,
            'blocks_placed' => 12,
            'blocks_destroyed' => 13,
            'blocks_travelled' => 14,
            'deaths' => 15,
            'mob_kills' => 16,
            'player_kills' => 17,
        ]);
        $prev = $player->replicate();

        IncrementPlayerStatsBatchJob::fromReservedPayload(
            serverId: ServerToken::factory()->create()->server_id,
            eventId: (string) Str::uuid(),
            payload: ['players' => [$player->uuid => []]],
        )->handle(app(ServerEventIdempotency::class));

        $player->refresh();
        expect($player->afk_time)->toEqual($prev->afk_time);
        expect($player->blocks_placed)->toEqual($prev->blocks_placed);
        expect($player->blocks_destroyed)->toEqual($prev->blocks_destroyed);
        expect($player->blocks_travelled)->toEqual($prev->blocks_travelled);
        expect($player->deaths)->toEqual($prev->deaths);
        expect($player->mob_kills)->toEqual($prev->mob_kills);
        expect($player->player_kills)->toEqual($prev->player_kills);
    });

    it('looks up existing batch players in a single query', function () {
        $players = MinecraftPlayer::factory()->count(3)->create(['deaths' => 1]);
        $serverToken = ServerToken::factory()->create();
        $job = IncrementPlayerStatsBatchJob::fromReservedPayload(
            serverId: $serverToken->server_id,
            eventId: (string) Str::uuid(),
            payload: ['players' => $players->mapWithKeys(fn ($player) => [$player->uuid => ['deaths' => 2]])->all()],
        );

        $playerSelects = 0;
        DB::listen(function (QueryExecuted $query) use (&$playerSelects) {
            if (str_starts_with(strtolower($query->sql), 'select') && str_contains($query->sql, 'players')) {
                $playerSelects++;
            }
        });

        $job->handle(app(ServerEventIdempotency::class));

        expect($playerSelects)->toBe(1);
        expect(MinecraftPlayer::query()->whereIn('uuid', $players->pluck('uuid'))->pluck('deaths')->all())
            ->toEqual([3, 3, 3]);
    });

    it('creates players missing from a batch', function () {
        Http::fake(['playerdb.co/*' => Http::response(['success' => false])]);
        $missingUuid = MinecraftUUID::random();
        $serverToken = ServerToken::factory()->create();
        $job = IncrementPlayerStatsBatchJob::fromReservedPayload(
            serverId: $serverToken->server_id,
            eventId: (string) Str::uuid(),
            payload: ['players' => [$missingUuid->trimmed() => ['deaths' => 4]]],
        );

        $job->handle(app(ServerEventIdempotency::class));

        expect(MinecraftPlayer::query()->where('uuid', $missingUuid->trimmed())->value('deaths'))->toBe(4);
    });
});
