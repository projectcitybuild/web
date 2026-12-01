<?php

use App\Domains\Commands\Services\CommandExecutionAnalyticsService;
use App\Models\CommandExecution;
use App\Models\MinecraftPlayer;
use App\Models\PlayerOpElevation;
use Illuminate\Support\Str;

it('aggregates command usage and distinct player counts in the database', function () {
    $this->travelTo('2026-07-14 12:00:00');

    $player = MinecraftPlayer::factory()->create();
    $otherPlayer = MinecraftPlayer::factory()->create();
    $elevation = PlayerOpElevation::factory()->for($player, 'player')->create();
    $createExecution = function (
        string $commandRoot,
        ?string $playerUuid,
        bool $wasOp,
        ?int $elevationId,
        string $createdAt,
    ): void {
        CommandExecution::create([
            'id' => Str::uuid()->toString(),
            'player_uuid' => $playerUuid,
            'elevation_id' => $elevationId,
            'actor_type' => 'player',
            'command_root' => $commandRoot,
            'command_input' => null,
            'was_op' => $wasOp,
            'outcome' => 'success',
            'created_at' => $createdAt,
        ]);
    };

    $createExecution('give', $player->uuid, true, $elevation->id, '2026-07-14 10:00:00');
    $createExecution('give', $player->uuid, true, $elevation->id, '2026-07-14 11:00:00');
    $createExecution('give', $otherPlayer->uuid, false, null, '2026-07-14 12:00:00');
    $createExecution('say', null, true, null, '2026-07-15 09:00:00');
    $createExecution('op', $player->uuid, false, null, '2026-07-15 09:30:00');

    $analytics = app(CommandExecutionAnalyticsService::class);
    $totals = $analytics->totalExecutionsByCommand()->keyBy('command_root');
    $distinctPlayers = $analytics->distinctPlayersByCommand()->keyBy('command_root');
    $overTime = $analytics->totalExecutionsByCommandOverTime(
        now()->startOfDay(),
        now()->addDay()->endOfDay(),
    );

    expect($totals->get('give')->execution_count)->toBe(3)
        ->and($distinctPlayers->get('give')->distinct_player_count)->toBe(2)
        ->and($distinctPlayers->get('say')->distinct_player_count)->toBe(0)
        ->and($analytics->mostFrequentlyUsedCommands()->first()->command_root)->toBe('give')
        ->and($analytics->commandsExecutedWhileOp())->toBe(3)
        ->and($analytics->commandsExecutedDuringElevations())->toBe(2)
        ->and($analytics->commandsExecutedOutsideElevations())->toBe(3);

    expect($overTime)
        ->toHaveCount(3)
        ->and($overTime->firstWhere('command_root', 'give')->execution_count)->toBe(3);
});
