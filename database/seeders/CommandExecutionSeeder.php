<?php

namespace Database\Seeders;

use App\Models\CommandExecution;
use App\Models\PlayerOpElevation;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

class CommandExecutionSeeder extends Seeder
{
    private const COMMAND_EXAMPLES = [
        [
            'command_root' => 'gamemode',
            'command_input' => 'gamemode creative Alex',
            'actor_type' => 'player',
            'was_op' => true,
            'outcome' => 'success',
        ],
        [
            'command_root' => 'give',
            'command_input' => 'give Alex minecraft:diamond 64',
            'actor_type' => 'player',
            'was_op' => true,
            'outcome' => 'success',
        ],
        [
            'command_root' => 'tp',
            'command_input' => 'tp Alex 0 80 0',
            'actor_type' => 'console',
            'was_op' => false,
            'outcome' => 'success',
        ],
        [
            'command_root' => 'weather',
            'command_input' => 'weather clear 600',
            'actor_type' => 'rcon',
            'was_op' => false,
            'outcome' => 'success',
        ],
        [
            'command_root' => 'effect',
            'command_input' => 'effect give Alex minecraft:speed 60 1',
            'actor_type' => 'player',
            'was_op' => true,
            'outcome' => 'failure',
        ],
        [
            'command_root' => 'clear',
            'command_input' => null,
            'actor_type' => 'command_block',
            'was_op' => false,
            'outcome' => 'unknown',
        ],
        [
            'command_root' => 'time',
            'command_input' => 'time set day',
            'actor_type' => 'player',
            'was_op' => true,
            'outcome' => 'success',
        ],
        [
            'command_root' => 'say',
            'command_input' => 'say Maintenance complete',
            'actor_type' => 'console',
            'was_op' => false,
            'outcome' => 'success',
        ],
    ];

    public function run(): void
    {
        $elevation = PlayerOpElevation::query()
            ->whereActive()
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->first();

        if ($elevation === null) {
            throw new RuntimeException('Create an active OP elevation before seeding command executions.');
        }

        if ($elevation->commandExecutions()->exists()) {
            return;
        }

        $executions = [];
        $startedAt = $elevation->started_at;

        for ($index = 0; $index < 55; $index++) {
            $example = self::COMMAND_EXAMPLES[$index % count(self::COMMAND_EXAMPLES)];

            $executions[] = [
                'id' => (string) Str::uuid(),
                'player_uuid' => $elevation->player->uuid,
                'elevation_id' => $elevation->id,
                ...$example,
                'created_at' => $startedAt->copy()->addSeconds($index)->toDateTimeString(),
            ];
        }

        CommandExecution::query()->insert($executions);
    }
}
