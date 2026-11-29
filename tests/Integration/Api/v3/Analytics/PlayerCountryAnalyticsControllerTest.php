<?php

use App\Models\MinecraftPlayer;
use Illuminate\Support\Facades\DB;

it('assigns each active player to one country using connection totals and tie-breakers', function () {
    $this->freezeTime(function () {
        $dominantCountryPlayer = MinecraftPlayer::factory()->create(['last_connected_at' => now('UTC')]);
        $recentTiePlayer = MinecraftPlayer::factory()->create(['last_connected_at' => now('UTC')]);
        $countryCodeTiePlayer = MinecraftPlayer::factory()->create(['last_connected_at' => now('UTC')]);
        $createdAt = now('UTC');

        DB::table('minecraft_player_country_activity')->insert([
            [
                'player_id' => $dominantCountryPlayer->id,
                'country_code' => 'US',
                'activity_date' => now('UTC')->subDays(20)->toDateString(),
                'connections' => 3,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ],
            [
                'player_id' => $dominantCountryPlayer->id,
                'country_code' => 'US',
                'activity_date' => now('UTC')->subDays(5)->toDateString(),
                'connections' => 2,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ],
            [
                'player_id' => $dominantCountryPlayer->id,
                'country_code' => 'CA',
                'activity_date' => now('UTC')->toDateString(),
                'connections' => 4,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ],
            [
                'player_id' => $recentTiePlayer->id,
                'country_code' => 'CA',
                'activity_date' => now('UTC')->subDays(2)->toDateString(),
                'connections' => 2,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ],
            [
                'player_id' => $recentTiePlayer->id,
                'country_code' => 'CA',
                'activity_date' => now('UTC')->subDay()->toDateString(),
                'connections' => 1,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ],
            [
                'player_id' => $recentTiePlayer->id,
                'country_code' => 'US',
                'activity_date' => now('UTC')->subDay()->toDateString(),
                'connections' => 2,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ],
            [
                'player_id' => $recentTiePlayer->id,
                'country_code' => 'US',
                'activity_date' => now('UTC')->toDateString(),
                'connections' => 1,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ],
            [
                'player_id' => $countryCodeTiePlayer->id,
                'country_code' => 'US',
                'activity_date' => now('UTC')->toDateString(),
                'connections' => 2,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ],
            [
                'player_id' => $countryCodeTiePlayer->id,
                'country_code' => 'CA',
                'activity_date' => now('UTC')->toDateString(),
                'connections' => 2,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ],
        ]);

        $this->getJson('http://api.localhost/v3/analytics/player-countries')
            ->assertOk()
            ->assertExactJson([
                'period_days' => 90,
                'total_players' => 3,
                'players_with_country' => 3,
                'earliest_activity_date' => now('UTC')->subDays(20)->toDateString(),
                'countries' => [
                    ['country_code' => 'CA', 'players' => 1],
                    ['country_code' => 'US', 'players' => 2],
                ],
            ]);
    });
});

it('excludes activity outside the trailing 90 UTC calendar days', function () {
    $this->freezeTime(function () {
        $knownCountryPlayer = MinecraftPlayer::factory()->create(['last_connected_at' => now('UTC')]);
        $unknownCountryPlayer = MinecraftPlayer::factory()->create(['last_connected_at' => now('UTC')]);
        $olderPlayer = MinecraftPlayer::factory()->create(['last_connected_at' => now('UTC')->subDays(90)]);
        $createdAt = now('UTC');
        $firstIncludedDate = now('UTC')->subDays(89)->toDateString();

        DB::table('minecraft_player_country_activity')->insert([
            [
                'player_id' => $knownCountryPlayer->id,
                'country_code' => 'US',
                'activity_date' => $firstIncludedDate,
                'connections' => 1,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ],
            [
                'player_id' => $olderPlayer->id,
                'country_code' => 'CA',
                'activity_date' => now('UTC')->subDays(90)->toDateString(),
                'connections' => 100,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ],
        ]);

        $this->getJson('http://api.localhost/v3/analytics/player-countries')
            ->assertOk()
            ->assertExactJson([
                'period_days' => 90,
                'total_players' => 2,
                'players_with_country' => 1,
                'earliest_activity_date' => $firstIncludedDate,
                'countries' => [
                    ['country_code' => 'US', 'players' => 1],
                ],
            ]);
    });
});
