<?php

use App\Core\Data\NotificationChannel;
use App\Core\Domains\MinecraftUUID\Data\MinecraftUUID;
use App\Domains\MinecraftStats\Data\PlayerStatIncrement;
use App\Domains\Pim\Notifications\OpRevokedNotification;
use App\Models\MinecraftPlayer;
use App\Models\PlayerOpElevation;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Notification::fake();
    Config::set('discord.webhook_op_elevation_channel', 'foo_bar');
});

it('requires server token', function () {
    $this->postJson('http://api.localhost/v3/server/pim/op/revoke')
        ->assertUnauthorized();

    $status = $this
        ->withServerToken()
        ->postJson('http://api.localhost/v3/server/pim/op/revoke')
        ->status();

    expect($status)->not->toEqual(401);
});

it('throws exception for invalid Minecraft UUID', function () {
    $stats = PlayerStatIncrement::random();

    $this->withServerToken()
        ->postJson('http://api.localhost/v3/server/pim/op/revoke', [
            'uuid' => 'invalid',
        ])
        ->assertInvalid(['uuid']);

    $this->withServerToken()
        ->postJson('http://api.localhost/v3/server/pim/op/revoke', [
            'uuid' => MinecraftUUID::random()->trimmed(),
        ])
        ->assertValid(['uuid']);
});

it('updates op elevation record', function () {
    $this->freezeTime(function ($now) {
        $now->setMicroseconds(0);

        $player = MinecraftPlayer::factory()->create();
        $elevation = PlayerOpElevation::factory()->active()->create([
            'player_id' => $player->id,
        ]);

        $this->withServerToken()
            ->postJson('http://api.localhost/v3/server/pim/op/revoke', [
                'uuid' => $player->uuid,
            ])
            ->assertOk();

        $elevation->refresh();
        expect($elevation->ended_at->equalTo($now))->toBeTrue();
    });
});

it('sends discord message when the player has no alias', function () {
    Queue::fake();
    $player = MinecraftPlayer::factory()->create([
        'alias' => null,
    ]);
    PlayerOpElevation::factory()->active()->create([
        'player_id' => $player->id,
    ]);

    $this->withServerToken()
        ->postJson('http://api.localhost/v3/server/pim/op/revoke', [
            'uuid' => $player->uuid,
        ]);

    Notification::assertSentOnDemand(
        OpRevokedNotification::class,
        function (OpRevokedNotification $notification, array $channels, object $notifiable) use ($player): bool {
            $message = $notification->toDiscord($notifiable);

            return $channels === [NotificationChannel::DISCORD->value]
                && $message->embeds[0]->author?->name === $player->uuid;
        },
    );
});

it('throws if not currently elevated', function () {
    $player = MinecraftPlayer::factory()->create();

    $this->withServerToken()
        ->postJson('http://api.localhost/v3/server/pim/op/revoke', [
            'uuid' => $player->uuid,
            'reason' => 'foo bar',
        ])
        ->assertNotFound();
});

it('checks ended_at to determine active elevation', function () {
    $player = MinecraftPlayer::factory()->create();
    PlayerOpElevation::factory()->active()->create([
        'player_id' => $player->id,
    ]);
    $this->withServerToken()
        ->postJson('http://api.localhost/v3/server/pim/op/revoke', [
            'uuid' => $player->uuid,
        ])
        ->assertOk();

    $player = MinecraftPlayer::factory()->create();
    PlayerOpElevation::factory()->ended()->create([
        'player_id' => $player->id,
    ]);
    $status = $this->withServerToken()
        ->postJson('http://api.localhost/v3/server/pim/op/revoke', [
            'uuid' => $player->uuid,
        ])
        ->status();

    expect($status)->not->toBe(200);
});
