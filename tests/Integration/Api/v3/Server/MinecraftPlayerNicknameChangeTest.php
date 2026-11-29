<?php

use App\Models\MinecraftPlayer;
use App\Models\MinecraftPlayerNicknameChange;
use Illuminate\Support\Str;

describe('nickname change ingestion', function () {
    it('requires a server token', function () {
        $this->postJson('http://api.localhost/v3/server/players/nickname-changes', [
            'uuid' => '652a2bc4-e8cd-405d-b7b6-98156ee2dc09',
            'new_nickname' => 'CityBuilder',
        ])->assertUnauthorized();
    });

    it('updates the current nickname and stores its history', function () {
        $this->freezeTime(function ($now) {
            $now->setMicroseconds(0);
            $player = MinecraftPlayer::factory()->create(['nickname' => 'OldName']);

            $this->withServerToken()
                ->postJson('http://api.localhost/v3/server/players/nickname-changes', [
                    'uuid' => $player->uuid,
                    'new_nickname' => 'CityBuilder',
                ])
                ->assertNoContent();

            $player->refresh();
            expect($player->nickname)->toBe('CityBuilder');

            $nicknameChange = MinecraftPlayerNicknameChange::query()->firstOrFail();
            expect($nicknameChange->player_id)->toBe($player->id);
            expect($nicknameChange->new_nickname)->toBe('CityBuilder');
            expect($nicknameChange->changed_at->toDateTimeString())->toBe($now->toDateTimeString());
        });
    });

    it('records nickname removal and clears the current nickname', function () {
        $player = MinecraftPlayer::factory()->create(['nickname' => 'CityBuilder']);

        $this->withServerToken()
            ->postJson('http://api.localhost/v3/server/players/nickname-changes', [
                'uuid' => $player->uuid,
            ])
            ->assertNoContent();

        expect($player->refresh()->nickname)->toBeNull();
        expect(MinecraftPlayerNicknameChange::query()->firstOrFail()->new_nickname)->toBeNull();
    });

    it('rejects invalid input and unknown players without recording a change', function () {
        $player = MinecraftPlayer::factory()->create(['nickname' => 'OldName']);

        $this->withServerToken()
            ->postJson('http://api.localhost/v3/server/players/nickname-changes', [
                'uuid' => 'invalid',
                'new_nickname' => 'CityBuilder',
            ])
            ->assertInvalid(['uuid']);

        $this->withServerToken()
            ->postJson('http://api.localhost/v3/server/players/nickname-changes', [
                'uuid' => $player->uuid,
                'new_nickname' => str_repeat('x', 192),
            ])
            ->assertInvalid(['new_nickname']);

        $this->withServerToken()
            ->postJson('http://api.localhost/v3/server/players/nickname-changes', [
                'uuid' => (string) Str::uuid(),
                'new_nickname' => 'CityBuilder',
            ])
            ->assertNotFound();

        expect($player->refresh()->nickname)->toBe('OldName');
        expect(MinecraftPlayerNicknameChange::query()->count())->toBe(0);
    });
});
