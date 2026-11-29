<?php

use App\Core\Domains\MinecraftUUID\Data\MinecraftUUID;
use App\Models\MinecraftPlayer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Telescope\Telescope;

beforeEach(function (): void {
    config([
        'database.connections.plan_import_testing' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => false,
        ],
    ]);

    DB::purge('plan_import_testing');

    $schema = Schema::connection('plan_import_testing');

    $schema->create('plan_users', function (Blueprint $table): void {
        $table->increments('id');
        $table->string('uuid', 36)->unique();
        $table->string('name', 36)->nullable();
        $table->bigInteger('registered');
    });
    $schema->create('plan_sessions', function (Blueprint $table): void {
        $table->increments('id');
        $table->unsignedInteger('user_id');
        $table->bigInteger('session_start');
        $table->bigInteger('session_end');
        $table->bigInteger('afk_time');
        $table->integer('deaths');
        $table->integer('mob_kills');
    });
    $schema->create('plan_kills', function (Blueprint $table): void {
        $table->increments('id');
        $table->string('killer_uuid', 36);
        $table->string('victim_uuid', 36);
        $table->string('server_uuid', 36);
        $table->string('weapon', 30);
        $table->bigInteger('date');
    });
    $schema->create('plan_nicknames', function (Blueprint $table): void {
        $table->increments('id');
        $table->string('uuid', 36);
        $table->string('nickname', 75);
        $table->string('server_uuid', 36);
        $table->bigInteger('last_used');
    });
    $schema->create('plan_world_times', function (Blueprint $table): void {
        $table->increments('id');
        $table->unsignedInteger('user_id');
        $table->unsignedInteger('world_id');
        $table->unsignedInteger('server_id');
        $table->unsignedInteger('session_id');
        $table->bigInteger('survival_time');
        $table->bigInteger('creative_time');
        $table->bigInteger('adventure_time');
        $table->bigInteger('spectator_time');
    });
    $schema->create('plan_votes', function (Blueprint $table): void {
        $table->increments('id');
        $table->string('user_name', 36);
        $table->string('service', 150);
        $table->integer('votes');
    });
});

it('imports supported Plan history and totals only once', function (): void {
    Cache::flush();
    Schema::dropIfExists('plan_import_records');

    $attacker = MinecraftUUID::random();
    $victim = MinecraftUUID::random();
    MinecraftPlayer::factory()->create([
        'uuid' => $attacker->trimmed(),
        'alias' => 'CurrentAlias',
        'sessions' => 5,
        'play_time' => 100,
        'afk_time' => 5,
        'deaths' => 1,
        'mob_kills' => 4,
        'player_kills' => 6,
    ]);

    $source = DB::connection('plan_import_testing');
    $source->table('plan_users')->insert([
        ['id' => 1, 'uuid' => $attacker->full(), 'name' => 'Attacker', 'registered' => 1735689600000],
        ['id' => 2, 'uuid' => $victim->full(), 'name' => 'Victim', 'registered' => 1735689600000],
    ]);
    $source->table('plan_sessions')->insert([
        'id' => 101,
        'user_id' => 1,
        'session_start' => 1735689600000,
        'session_end' => 1735689660000,
        'afk_time' => 15000,
        'deaths' => 2,
        'mob_kills' => 3,
    ]);
    $source->table('plan_kills')->insert([
        'id' => 201,
        'killer_uuid' => $attacker->full(),
        'victim_uuid' => $victim->full(),
        'server_uuid' => MinecraftUUID::random()->full(),
        'weapon' => 'DIAMOND_SWORD',
        'date' => 1735689660000,
    ]);
    $source->table('plan_nicknames')->insert([
        'id' => 301,
        'uuid' => $attacker->full(),
        'nickname' => 'EarlierName',
        'server_uuid' => MinecraftUUID::random()->full(),
        'last_used' => 1735689660000,
    ]);
    $source->table('plan_world_times')->insert([
        'id' => 401,
        'user_id' => 1,
        'world_id' => 17,
        'server_id' => 1,
        'session_id' => 101,
        'survival_time' => 120000,
        'creative_time' => 0,
        'adventure_time' => 0,
        'spectator_time' => 0,
    ]);
    $source->table('plan_votes')->insert([
        'id' => 501,
        'user_name' => 'Attacker',
        'service' => 'OriginalVoteSite',
        'votes' => 3,
    ]);

    $this->artisan('plan:import', [
        '--source' => 'plan_import_testing',
        '--chunk' => 1,
    ])
        ->expectsOutputToContain('Importing Plan records...')
        ->expectsOutputToContain('9/9')
        ->assertExitCode(0);

    expect(Schema::hasTable('plan_import_records'))->toBeFalse();

    $attackerPlayer = DB::table('players')->where('uuid', $attacker->trimmed())->first();
    $victimPlayer = DB::table('players')->where('uuid', $victim->trimmed())->first();
    $legacyVotes = DB::table('minecraft_votes')
        ->where('player_id', $attackerPlayer->id)
        ->get();

    expect($attackerPlayer)->not->toBeNull()
        ->and($attackerPlayer->alias)->toBe('CurrentAlias')
        ->and($attackerPlayer->sessions)->toBe(6)
        ->and($attackerPlayer->play_time)->toBe(160)
        ->and($attackerPlayer->afk_time)->toBe(20)
        ->and($attackerPlayer->deaths)->toBe(3)
        ->and($attackerPlayer->mob_kills)->toBe(7)
        ->and($attackerPlayer->player_kills)->toBe(7)
        ->and($victimPlayer)->not->toBeNull()
        ->and($legacyVotes)->toHaveCount(3)
        ->and($legacyVotes->pluck('service_name')->unique()->all())->toBe(['legacy'])
        ->and($legacyVotes->pluck('event_id')->unique())->toHaveCount(3)
        ->and($legacyVotes->pluck('voted_at')->unique()->all())->toBe(['2022-05-31 00:00:00'])
        ->and($legacyVotes->pluck('source_timestamp')->unique()->all())->toBe([1653955200000])
        ->and(DB::table('minecraft_player_world_times')->count())->toBe(1);

    $this->assertDatabaseHas('minecraft_player_sessions', [
        'player_id' => $attackerPlayer->id,
        'seconds' => 60,
        'starts_at' => '2025-01-01 00:00:00',
        'ends_at' => '2025-01-01 00:01:00',
    ]);
    $this->assertDatabaseHas('minecraft_player_kills', [
        'player_id' => $attackerPlayer->id,
        'victim_player_id' => $victimPlayer->id,
        'weapon' => 'DIAMOND_SWORD',
    ]);
    $this->assertDatabaseHas('minecraft_player_nickname_changes', [
        'player_id' => $attackerPlayer->id,
        'new_nickname' => 'EarlierName',
    ]);

    $this->artisan('plan:import', [
        '--source' => 'plan_import_testing',
        '--chunk' => 1,
    ])->assertExitCode(0);

    $attackerPlayer = DB::table('players')->where('uuid', $attacker->trimmed())->first();

    expect(DB::table('minecraft_player_sessions')->count())->toBe(1)
        ->and(DB::table('minecraft_player_kills')->count())->toBe(1)
        ->and(DB::table('minecraft_player_nickname_changes')->count())->toBe(1)
        ->and(DB::table('minecraft_votes')->count())->toBe(3)
        ->and(DB::table('minecraft_player_world_times')->count())->toBe(1)
        ->and($attackerPlayer->sessions)->toBe(6)
        ->and($attackerPlayer->play_time)->toBe(160)
        ->and($attackerPlayer->player_kills)->toBe(7);
});

it('reports when there are no Plan records to process', function (): void {
    Telescope::$shouldRecord = true;

    $this->artisan('plan:import', [
        '--source' => 'plan_import_testing',
    ])
        ->expectsOutputToContain('No Plan records to process.')
        ->assertExitCode(0);

    expect(Telescope::isRecording())->toBeFalse();
});

it('rejects unsafe Plan database names', function (): void {
    config(['database.connections.plan_import.database' => 'plan; DROP DATABASE app']);

    $this->artisan('plan:setup')->assertExitCode(1);
});
