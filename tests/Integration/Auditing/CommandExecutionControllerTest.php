<?php

use App\Domains\Commands\Data\CommandActorType;
use App\Http\Routes\RoutesWebAdmin;
use App\Models\Account;
use App\Models\CommandExecution;
use App\Models\MinecraftPlayer;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['inertia.ssr.enabled' => false]);
});

it('filters and sorts command usage for administrators', function () {
    $this->actingAs($this->adminAccount());
    $alphaPlayer = MinecraftPlayer::factory()->create(['alias' => 'Alpha Player']);
    $zuluPlayer = MinecraftPlayer::factory()->create(['alias' => 'Zulu Player']);

    CommandExecution::query()->insert([
        [
            'id' => Str::uuid()->toString(),
            'player_id' => $alphaPlayer->id,
            'actor_type' => 'player',
            'command_root' => 'zebra',
            'command_input' => 'warp home',
            'world_uuid' => null,
            'x' => null,
            'y' => null,
            'z' => null,
            'pitch' => null,
            'yaw' => null,
            'was_op' => true,
            'outcome' => 'success',
            'created_at' => now()->subMinute()->toDateTimeString(),
        ],
        [
            'id' => Str::uuid()->toString(),
            'player_id' => $alphaPlayer->id,
            'actor_type' => 'player',
            'command_root' => 'alpha',
            'command_input' => 'world spawn',
            'world_uuid' => '123e4567-e89b-12d3-a456-426614174000',
            'x' => 12.5,
            'y' => 64,
            'z' => -8.25,
            'pitch' => 30,
            'yaw' => 180,
            'was_op' => false,
            'outcome' => 'success',
            'created_at' => now()->subMinutes(2)->toDateTimeString(),
        ],
        [
            'id' => Str::uuid()->toString(),
            'player_id' => $zuluPlayer->id,
            'actor_type' => 'player',
            'command_root' => 'beta',
            'command_input' => 'warp secret',
            'world_uuid' => null,
            'x' => null,
            'y' => null,
            'z' => null,
            'pitch' => null,
            'yaw' => null,
            'was_op' => true,
            'outcome' => 'success',
            'created_at' => now()->subMinutes(3)->toDateTimeString(),
        ],
        [
            'id' => Str::uuid()->toString(),
            'player_id' => null,
            'actor_type' => 'console',
            'command_root' => 'gamma',
            'command_input' => 'say hello',
            'world_uuid' => null,
            'x' => null,
            'y' => null,
            'z' => null,
            'pitch' => null,
            'yaw' => null,
            'was_op' => false,
            'outcome' => 'failure',
            'created_at' => now()->subMinutes(4)->toDateTimeString(),
        ],
    ]);

    $this->get(route(RoutesWebAdmin::AUDITING_COMMAND_EXECUTIONS_INDEX, [
        'search' => 'Alpha',
        'actor_type' => CommandActorType::PLAYER->value,
        'outcome' => 'success',
        'sort' => 'commandRoot',
        'direction' => 'asc',
    ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('CommandExecutions/CommandExecutionList')
            ->where('filters.search', 'Alpha')
            ->where('filters.actor_type', 'player')
            ->where('filters.outcome', 'success')
            ->where('sort', 'commandRoot')
            ->where('direction', 'asc')
            ->has('executions.data', 2)
            ->where('executions.data.0.commandRoot', 'alpha')
            ->where('executions.data.0.worldUuid', '123e4567-e89b-12d3-a456-426614174000')
            ->where('executions.data.0.x', 12.5)
            ->where('executions.data.0.y', 64)
            ->where('executions.data.0.z', -8.25)
            ->where('executions.data.0.pitch', 30)
            ->where('executions.data.0.yaw', 180)
            ->where('executions.data.0.player', 'Alpha Player')
            ->where('executions.data.1.commandRoot', 'zebra')
            ->where('executions.data.1.wasOp', true)
        );
});

it('filters command usage by command text', function () {
    $this->actingAs($this->adminAccount());
    $player = MinecraftPlayer::factory()->create(['alias' => 'Command Player']);

    CommandExecution::query()->insert([
        [
            'id' => Str::uuid()->toString(),
            'player_id' => $player->id,
            'actor_type' => 'player',
            'command_root' => 'warp',
            'command_input' => 'warp home',
            'was_op' => false,
            'outcome' => 'success',
            'created_at' => now()->toDateTimeString(),
        ],
        [
            'id' => Str::uuid()->toString(),
            'player_id' => $player->id,
            'actor_type' => 'player',
            'command_root' => 'say',
            'command_input' => 'say hello',
            'was_op' => false,
            'outcome' => 'success',
            'created_at' => now()->toDateTimeString(),
        ],
    ]);

    $this->get(route(RoutesWebAdmin::AUDITING_COMMAND_EXECUTIONS_INDEX, ['search' => 'home']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('CommandExecutions/CommandExecutionList')
            ->has('executions.data', 1)
            ->where('executions.data.0.commandInput', 'warp home')
        );
});

it('rejects invalid command usage filter values', function () {
    $this->actingAs($this->adminAccount())
        ->get(route(RoutesWebAdmin::AUDITING_COMMAND_EXECUTIONS_INDEX, [
            'actor_type' => 'invalid',
            'outcome' => 'invalid',
        ]))
        ->assertSessionHasErrors(['actor_type', 'outcome']);
});

it('forbids non-administrators from viewing command usage', function () {
    $this->actingAs(Account::factory()->create())
        ->get(route(RoutesWebAdmin::AUDITING_COMMAND_EXECUTIONS_INDEX))
        ->assertForbidden();
});
