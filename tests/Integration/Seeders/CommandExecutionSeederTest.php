<?php

use App\Models\CommandExecution;
use App\Models\MinecraftPlayer;
use App\Models\PlayerOpElevation;
use Database\Seeders\CommandExecutionSeeder;
use RuntimeException;

it('seeds a varied paginated history once for the latest active elevation', function () {
    $this->travelTo(now()->startOfSecond());

    $player = MinecraftPlayer::factory()->create();
    $olderElevation = PlayerOpElevation::factory()
        ->for($player, 'player')
        ->active()
        ->create(['started_at' => now()->subHours(2)]);
    $latestElevation = PlayerOpElevation::factory()
        ->for($player, 'player')
        ->active()
        ->create(['started_at' => now()->subHour()]);

    $seeder = new CommandExecutionSeeder;
    $seeder->run();
    $seeder->run();

    $this->assertDatabaseCount(CommandExecution::class, 55);
    $this->assertDatabaseHas(CommandExecution::class, [
        'elevation_id' => $latestElevation->id,
        'player_uuid' => $player->uuid,
        'command_root' => 'clear',
        'command_input' => null,
        'actor_type' => 'command_block',
        'was_op' => false,
        'outcome' => 'unknown',
    ]);

    expect(CommandExecution::query()
        ->where('elevation_id', $latestElevation->id)
        ->distinct()
        ->count('command_root'))->toBe(8);

    expect(CommandExecution::query()
        ->where('elevation_id', $olderElevation->id)
        ->exists())->toBeFalse();
});

it('requires an active elevation', function () {
    expect(fn () => (new CommandExecutionSeeder)->run())
        ->toThrow(RuntimeException::class, 'Create an active OP elevation before seeding command executions.');
});
