<?php

use App\Domains\Bans\Data\UnbanType;
use App\Models\GamePlayerBan;
use App\Models\MinecraftPlayer;

it('expires due active bans without changing future or manually ended bans', function () {
    $this->travelTo('2026-12-08 14:00:00');

    $expiredBan = GamePlayerBan::factory()
        ->bannedBy(MinecraftPlayer::factory())
        ->bannedPlayer(MinecraftPlayer::factory())
        ->expired()
        ->create(['unbanned_at' => null]);
    $futureBan = GamePlayerBan::factory()
        ->bannedBy(MinecraftPlayer::factory())
        ->bannedPlayer(MinecraftPlayer::factory())
        ->temporary()
        ->create(['unbanned_at' => null]);
    $manuallyUnbannedBan = GamePlayerBan::factory()
        ->bannedBy(MinecraftPlayer::factory())
        ->bannedPlayer(MinecraftPlayer::factory())
        ->expired()
        ->inactive()
        ->create();

    $this->artisan('bans:expire')->assertSuccessful();

    $expiredBan->refresh();
    expect($expiredBan->getRawOriginal('unbanned_at'))->not->toBeNull()
        ->and($expiredBan->unban_type)->toBe(UnbanType::EXPIRED);

    $futureBan->refresh();
    expect($futureBan->getRawOriginal('unbanned_at'))->toBeNull();

    $manuallyUnbannedBan->refresh();
    expect($manuallyUnbannedBan->unban_type)->toBe(UnbanType::MANUAL);
});
