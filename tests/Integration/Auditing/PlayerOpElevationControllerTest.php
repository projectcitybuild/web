<?php

use App\Models\Account;
use App\Models\CommandExecution;
use App\Models\MinecraftPlayer;
use App\Models\PlayerOpElevation;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['inertia.ssr.enabled' => false]);
});

it('renders grantor details and a paginated command history', function () {
    $admin = $this->adminAccount();
    $this->actingAs($admin);

    $player = MinecraftPlayer::factory()->create(['alias' => 'Audit Player']);
    $elevation = PlayerOpElevation::factory()
        ->for($player, 'player')
        ->create([
            'started_at' => now()->subHour(),
            'ended_at' => now(),
        ]);

    $elevation->audits()->create([
        'event' => 'created',
        'user_type' => $admin->getMorphClass(),
        'user_id' => $admin->getKey(),
        'old_values' => [],
        'new_values' => [],
    ]);

    $commands = [];

    for ($index = 0; $index < 55; $index++) {
        $commands[] = [
            'id' => Str::uuid()->toString(),
            'player_uuid' => $player->uuid,
            'elevation_id' => $elevation->id,
            'actor_type' => 'player',
            'command_root' => 'say',
            'command_input' => "say {$index}",
            'was_op' => true,
            'outcome' => 'success',
            'created_at' => now()->subSeconds($index)->toDateTimeString(),
        ];
    }

    CommandExecution::query()->insert($commands);

    $this->get(route('auditing.op-elevations.show', $elevation))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('OpElevations/OpElevationShow')
            ->where('elevation.player.alias', 'Audit Player')
            ->where('elevation.grantor', $admin->username)
            ->where('elevation.startedAt', $elevation->started_at->toIso8601String())
            ->where('elevation.endedAt', $elevation->ended_at->toIso8601String())
            ->where('commands.total', 55)
            ->has('commands.data', 50)
            ->where('commands.data.0.commandInput', 'say 0')
            ->where('commands.data.0.actorType', 'player')
            ->where('commands.data.0.wasOp', true)
            ->where('commands.data.0.outcome', 'success')
        );
});

it('forbids non-administrators from viewing elevation command histories', function () {
    $elevation = PlayerOpElevation::factory()->create();

    $this->actingAs(Account::factory()->create())
        ->get(route('auditing.op-elevations.show', $elevation))
        ->assertForbidden();
});
