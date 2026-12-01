<?php

use App\Models\MinecraftPlayer;
use App\Models\MinecraftPlayerKill;
use App\Models\ServerToken;
use Illuminate\Support\Str;

it('records player kill events idempotently and rejects payload conflicts', function () {
    $serverToken = ServerToken::factory()->create();
    $attacker = MinecraftPlayer::factory()->create();
    $victim = MinecraftPlayer::factory()->create();
    $event = [
        'event_id' => Str::uuid()->toString(),
        'event_type' => 'minecraft.player_kill',
        'payload' => [
            'attacker_uuid' => $attacker->uuid,
            'victim_uuid' => $victim->uuid,
            'weapon' => 'sword',
            'killed_at' => now()->toIso8601String(),
        ],
    ];

    $this->withServerToken($serverToken)
        ->postJson('http://api.localhost/v3/server/stats/kills', $event)
        ->assertNoContent();

    $this->withServerToken($serverToken)
        ->postJson('http://api.localhost/v3/server/stats/kills', $event)
        ->assertNoContent();

    $event['payload']['weapon'] = 'bow';
    $this->withServerToken($serverToken)
        ->postJson('http://api.localhost/v3/server/stats/kills', $event)
        ->assertStatus(409);

    $this->assertDatabaseCount(MinecraftPlayerKill::tableName(), 1);
    $this->assertDatabaseHas(MinecraftPlayerKill::tableName(), [
        'event_id' => $event['event_id'],
        'player_id' => $attacker->id,
        'victim_player_id' => $victim->id,
    ]);
});
