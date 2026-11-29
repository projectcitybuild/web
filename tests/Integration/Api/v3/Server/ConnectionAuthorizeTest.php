<?php

use App\Core\Domains\MinecraftUUID\Data\MinecraftUUID;
use App\Domains\Analytics\Services\GeoIpCountryLookup;
use App\Models\Account;
use App\Models\Badge;
use App\Models\Donation;
use App\Models\DonationPerk;
use App\Models\DonationTier;
use App\Models\GameIPBan;
use App\Models\GamePlayerBan;
use App\Models\MinecraftPlayer;
use App\Models\MinecraftPlayerIp;
use App\Models\PlayerOpElevation;
use App\Models\Role;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\Fluent\AssertableJson;
use Mockery;

it('requires server token', function () {
    $this->postJson('http://api.localhost/v3/server/connection/authorize')
        ->assertUnauthorized();

    $status = $this
        ->withServerToken()
        ->postJson('http://api.localhost/v3/server/connection/authorize', [
            'uuid' => MinecraftUUID::random()->trimmed(),
        ])
        ->status();

    expect($status)->not->toEqual(401);
});

it('throws exception for invalid Minecraft UUID', function () {
    $this->withServerToken()
        ->postJson('http://api.localhost/v3/server/connection/authorize', [
            'uuid' => 'invalid',
        ])
        ->assertInvalid(['uuid']);
});

it('creates new player', function () {
    $this->freezeTime(function ($now) {
        $now->setMicroseconds(0);
        $uuid = MinecraftUUID::random()->trimmed();

        $this->withServerToken()
            ->postJson('http://api.localhost/v3/server/connection/authorize', [
                'uuid' => $uuid,
                'alias' => 'foo',
            ])
            ->assertJson(fn (AssertableJson $json) => $json
                ->where('bans', null)
                ->whereContains('player.player', [
                    'account_id' => null,
                    'uuid' => $uuid,
                    'alias' => 'foo',
                    'nickname' => null,
                    'last_connected_at' => $now->toISOString(),
                    'created_at' => $now->toISOString(),
                    'updated_at' => $now->toISOString(),
                ])
                ->missing('player.player.last_seen_at') // null for first-time joiners
                ->where('player.account', null)
                ->where('player.roles', [])
                ->where('player.badges', [])
                ->etc()
            );
    });
});

describe('existing player', function () {
    it('returns data for member', function () {
        $this->freezeTime(function ($now) {
            $now->setMicroseconds(0);
            $role = Role::factory()->member()->create();
            $account = Account::factory()->create();
            $player = MinecraftPlayer::factory()->for($account)->create();

            $this->withServerToken()
                ->postJson('http://api.localhost/v3/server/connection/authorize', [
                    'uuid' => $player->uuid,
                    'alias' => $player->alias,
                ])
                ->assertJson(fn (AssertableJson $json) => $json
                    ->where('bans', null)
                    ->whereContains('player.player', [
                        'account_id' => $account->id,
                        'uuid' => $player->uuid,
                        'alias' => $player->alias,
                        'nickname' => $player->nickname,
                        'last_seen_at' => $now->toISOString(),
                        'last_connected_at' => $now->toISOString(),
                        'created_at' => $now->toISOString(),
                        'updated_at' => $now->toISOString(),
                    ])
                    ->whereContains('player.account', [
                        'account_id' => $account->id,
                    ])
                    ->whereContains('player.roles.0', [
                        'id' => $role->id,
                    ])
                    ->etc()
                );
        });
    });

    it('updates alias', function () {
        $this->freezeTime(function ($now) {
            $now->setMicroseconds(0);
            $account = Account::factory()->create();
            $player = MinecraftPlayer::factory()->for($account)->create();

            $this->withServerToken()
                ->postJson('http://api.localhost/v3/server/connection/authorize', [
                    'uuid' => $player->uuid,
                    'alias' => 'updated',
                ])
                ->assertJson(fn (AssertableJson $json) => $json
                    ->where('player.player.alias', 'updated')
                    ->etc()
                );
        });
    });

    it('updates last_connected_at', function () {
        $this->freezeTime(function ($now) {
            $now->setMicroseconds(0);

            $prev = now()->subWeek()->setMicroseconds(0);
            $player = MinecraftPlayer::factory()->create(['last_connected_at' => $prev]);
            expect($player->last_connected_at)->toEqual($prev);

            $this->withServerToken()
                ->postJson('http://api.localhost/v3/server/connection/authorize', [
                    'uuid' => $player->uuid,
                ]);

            $player->refresh();
            expect($player->last_connected_at)->toEqual($now);
        });
    });

    it('updates last_seen_at if no ban', function () {
        $this->freezeTime(function (Carbon $now) {
            $now->setMicroseconds(0);

            $prev = now()->subWeek()->setMicroseconds(0);
            $player = MinecraftPlayer::factory()->create(['last_seen_at' => $prev]);
            expect($player->last_seen_at)->toEqual($prev);

            $this->withServerToken()
                ->postJson('http://api.localhost/v3/server/connection/authorize', [
                    'uuid' => $player->uuid,
                ]);

            $player->refresh();
            expect($player->last_seen_at)->toEqual($now);

            // Player cannot join if banned, so last_seen_at should remain untouched
            $prev = $now->copy();
            $now->addWeek();
            GamePlayerBan::factory()->bannedPlayer($player)->create();
            $this->withServerToken()
                ->postJson('http://api.localhost/v3/server/connection/authorize', [
                    'uuid' => $player->uuid,
                ]);

            $player->refresh();
            expect($player->last_seen_at)->toEqual($prev);
        });
    });

    it('contains non-member roles', function () {
        $role = Role::factory()->create();

        $account = Account::factory()->create();
        $account->roles()->sync($role);

        $player = MinecraftPlayer::factory()->create([
            'account_id' => $account->id,
        ]);

        $this->withServerToken()
            ->postJson('http://api.localhost/v3/server/connection/authorize', [
                'uuid' => $player->uuid,
            ])
            ->assertJson(fn (AssertableJson $json) => $json
                ->count('player.roles', 1)
                ->has('player.roles', 1, fn (AssertableJson $json) => $json
                    ->where('id', $role->id)
                    ->where('role_type', $role->role_type)
                    ->where('minecraft_name', $role->minecraft_name)
                    ->where('minecraft_display_name', $role->minecraft_display_name)
                    ->where('minecraft_hover_text', $role->minecraft_hover_text)
                    ->etc()
                )
                ->etc()
            );
    });

    it('contains role + donor tiers', function () {
        $role = Role::factory()->create();
        $account = Account::factory()->create();
        $account->roles()->sync($role);
        $player = MinecraftPlayer::factory()->for($account)->create();

        $donorTierRole = Role::factory()->create();
        $donorTier = DonationTier::factory()->for($donorTierRole)->create();
        $donation = Donation::factory()->create();

        DonationPerk::factory()
            ->notExpired()
            ->for($donation)
            ->for($donorTier)
            ->for($account)
            ->create();

        $this->withServerToken()
            ->postJson('http://api.localhost/v3/server/connection/authorize', [
                'uuid' => $player->uuid,
            ])
            ->assertJson(fn (AssertableJson $json) => $json
                ->count('player.roles', 2)
                ->has('player.roles.0', fn (AssertableJson $json) => $json
                    ->where('id', $role->id)
                    ->where('role_type', $role->role_type)
                    ->where('minecraft_name', $role->minecraft_name)
                    ->where('minecraft_display_name', $role->minecraft_display_name)
                    ->where('minecraft_hover_text', $role->minecraft_hover_text)
                    ->etc()
                )
                ->has('player.roles.1', fn (AssertableJson $json) => $json
                    ->where('id', $donorTierRole->id)
                    ->where('role_type', $donorTierRole->role_type)
                    ->where('minecraft_name', $donorTierRole->minecraft_name)
                    ->where('minecraft_display_name', $donorTierRole->minecraft_display_name)
                    ->where('minecraft_hover_text', $donorTierRole->minecraft_hover_text)
                    ->etc()
                )
                ->etc()
            );
    });

    it('contains default role + donor tiers', function () {
        $role = Role::factory()->member()->create();
        $account = Account::factory()->create();
        $player = MinecraftPlayer::factory()->for($account)->create();

        $donorTierRole = Role::factory()->create();
        $donorTier = DonationTier::factory()->for($donorTierRole)->create();
        $donation = Donation::factory()->create();

        DonationPerk::factory()
            ->notExpired()
            ->for($donation)
            ->for($donorTier)
            ->for($account)
            ->create();

        $this->withServerToken()
            ->postJson('http://api.localhost/v3/server/connection/authorize', [
                'uuid' => $player->uuid,
            ])
            ->assertJson(fn (AssertableJson $json) => $json
                ->count('player.roles', 2)
                ->has('player.roles.0', fn (AssertableJson $json) => $json
                    ->where('id', $role->id)
                    ->where('role_type', $role->role_type)
                    ->where('minecraft_name', $role->minecraft_name)
                    ->where('minecraft_display_name', $role->minecraft_display_name)
                    ->where('minecraft_hover_text', $role->minecraft_hover_text)
                    ->etc()
                )
                ->has('player.roles.1', fn (AssertableJson $json) => $json
                    ->where('id', $donorTierRole->id)
                    ->where('role_type', $donorTierRole->role_type)
                    ->where('minecraft_name', $donorTierRole->minecraft_name)
                    ->where('minecraft_display_name', $donorTierRole->minecraft_display_name)
                    ->where('minecraft_hover_text', $donorTierRole->minecraft_hover_text)
                    ->etc()
                )
                ->etc()
            );
    });

    it('contains badges', function () {
        $badge = Badge::factory()->create();
        $account = Account::factory()->create();
        $account->badges()->sync($badge);

        $player = MinecraftPlayer::factory()->create([
            'account_id' => $account->id,
        ]);

        $this->withServerToken()
            ->postJson('http://api.localhost/v3/server/connection/authorize', [
                'uuid' => $player->uuid,
            ])
            ->assertJson(fn (AssertableJson $json) => $json
                ->count('player.badges', 2)
                ->has('player.badges.0', fn (AssertableJson $json) => $json
                    ->where('id', $badge->id)
                    ->where('unicode_icon', $badge->unicode_icon)
                    ->where('display_name', $badge->display_name)
                    ->etc()
                )
                ->has('player.badges.1', fn (AssertableJson $json) => $json
                    ->where('unicode_icon', '⌚')
                    ->where('display_name', '0.00 years on PCB')
                    ->etc()
                )
                ->etc()
            );
    });

    it('contains active op elevation', function () {
        $account = Account::factory()->create();
        $player = MinecraftPlayer::factory()->create([
            'account_id' => $account->id,
        ]);
        $elevation = PlayerOpElevation::factory()->active()->create([
            'player_id' => $player->id,
        ]);

        $this->withServerToken()
            ->postJson('http://api.localhost/v3/server/connection/authorize', [
                'uuid' => $player->uuid,
            ])
            ->assertJson(fn (AssertableJson $json) => $json
                ->whereContains('player.elevation', [
                    'id' => $elevation->id,
                    'reason' => $elevation->reason,
                    'started_at' => $elevation->started_at->toISOString(),
                    'ended_at' => $elevation->ended_at->toISOString(),
                ])
                ->etc()
            );
    });

    it('does not contain ended op elevation', function () {
        $account = Account::factory()->create();
        $player = MinecraftPlayer::factory()->create([
            'account_id' => $account->id,
        ]);
        PlayerOpElevation::factory()->ended()->create([
            'player_id' => $player->id,
        ]);

        $this->withServerToken()
            ->postJson('http://api.localhost/v3/server/connection/authorize', [
                'uuid' => $player->uuid,
            ])
            ->assertJson(fn (AssertableJson $json) => $json
                ->whereContains('player.elevation', null)
                ->etc()
            );
    });
});

describe('banned', function () {
    it('contains uuid ban', function () {
        $player = MinecraftPlayer::factory()->create();
        $ban = GamePlayerBan::factory()
            ->bannedPlayer($player)
            ->temporary()
            ->create();

        $this->withServerToken()
            ->postJson('http://api.localhost/v3/server/connection/authorize', [
                'uuid' => $player->uuid,
            ])
            ->assertJson(fn (AssertableJson $json) => $json
                ->has('bans.uuid', fn (AssertableJson $json) => $json
                    ->where('reason', $ban->reason)
                    ->where('expires_at', $ban->expires_at->toISOString())
                    ->where('created_at', $ban->created_at->toISOString())
                    ->where('updated_at', $ban->updated_at->toISOString())
                    ->etc()
                )
                ->where('player', null)
                ->etc()
            );
    });

    it('contains ip ban', function () {
        $player = MinecraftPlayer::factory()->create();

        $ban = GameIPBan::factory()
            ->bannedBy(MinecraftPlayer::factory())
            ->create(['ip_address' => '192.168.0.1']);

        $this->withServerToken()
            ->postJson('http://api.localhost/v3/server/connection/authorize', [
                'uuid' => $player->uuid,
                'ip' => '192.168.0.1',
            ])
            ->assertJson(fn (AssertableJson $json) => $json
                ->has('bans.ip', fn (AssertableJson $json) => $json
                    ->where('ip_address', $ban->ip_address)
                    ->where('reason', $ban->reason)
                    ->where('created_at', $ban->created_at->toISOString())
                    ->where('updated_at', $ban->updated_at->toISOString())
                    ->etc()
                )
                ->where('player', null)
                ->etc()
            );
    });
});

describe('ip tracking', function () {
    it('creates ip record with times_connected = 1 on first connection', function () {
        $player = MinecraftPlayer::factory()->create();

        $this->withServerToken()
            ->postJson('http://api.localhost/v3/server/connection/authorize', [
                'uuid' => $player->uuid,
                'ip' => '127.0.0.1',
            ])
            ->assertOk();

        $this->assertDatabaseHas(MinecraftPlayerIp::tableName(), [
            'player_id' => $player->id,
            'ip' => '127.0.0.1',
            'times_connected' => 1,
        ]);
    });

    it('increments times_connected and updates updated_at using travel', function () {
        $this->freezeTime(function ($now) {
            $player = MinecraftPlayer::factory()->create();

            $payload = [
                'uuid' => $player->uuid,
                'ip' => '127.0.0.1',
            ];

            $this->withServerToken()
                ->postJson('http://api.localhost/v3/server/connection/authorize', $payload)
                ->assertOk();

            $this->assertDatabaseHas(MinecraftPlayerIp::tableName(), [
                'player_id' => $player->id,
                'ip' => '127.0.0.1',
                'times_connected' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $prev = $now->copy();
            $next = $now->copy()->addWeek();
            $this->travel(1)->week();

            $this->withServerToken()
                ->postJson('http://api.localhost/v3/server/connection/authorize', $payload)
                ->assertOk();

            $this->assertDatabaseHas(MinecraftPlayerIp::tableName(), [
                'player_id' => $player->id,
                'ip' => '127.0.0.1',
                'times_connected' => 2,
                'created_at' => $prev,
                'updated_at' => $next,
            ]);
        });
    });

    describe('country activity recording', function () {
        it('does not resolve invalid, private, or reserved IP addresses', function () {
            config([
                'services.geoip.country_database' => storage_path('framework/testing/missing-country-database.mmdb'),
            ]);
            $countryLookup = new GeoIpCountryLookup;

            expect($countryLookup->lookup('invalid'))->toBeNull();
            expect($countryLookup->lookup('127.0.0.1'))->toBeNull();
            expect($countryLookup->lookup('192.168.1.10'))->toBeNull();
            expect($countryLookup->lookup('::1'))->toBeNull();
        });

        it('increments daily country activity while preserving IP connection tracking', function () {
            $player = MinecraftPlayer::factory()->create();
            $countryLookup = Mockery::mock(GeoIpCountryLookup::class);
            $countryLookup->shouldReceive('lookup')
                ->with('8.8.8.8')
                ->twice()
                ->andReturn('US');
            $countryLookup->shouldReceive('lookup')
                ->with('1.1.1.1')
                ->once()
                ->andReturn('CA');
            $this->app->instance(GeoIpCountryLookup::class, $countryLookup);

            $this->freezeTime(function ($now) use ($player) {
                $firstDate = $now->copy()->setTimezone('UTC')->toDateString();

                $this->withServerToken()
                    ->postJson('http://api.localhost/v3/server/connection/authorize', [
                        'uuid' => $player->uuid,
                        'ip' => '8.8.8.8',
                    ])
                    ->assertOk();
                $this->withServerToken()
                    ->postJson('http://api.localhost/v3/server/connection/authorize', [
                        'uuid' => $player->uuid,
                        'ip' => '8.8.8.8',
                    ])
                    ->assertOk();

                $this->travel(1)->day();
                $secondDate = now('UTC')->toDateString();
                $this->withServerToken()
                    ->postJson('http://api.localhost/v3/server/connection/authorize', [
                        'uuid' => $player->uuid,
                        'ip' => '1.1.1.1',
                    ])
                    ->assertOk();

                $this->assertDatabaseHas('minecraft_player_country_activity', [
                    'player_id' => $player->id,
                    'country_code' => 'US',
                    'activity_date' => $firstDate,
                    'connections' => 2,
                ]);
                $this->assertDatabaseHas('minecraft_player_country_activity', [
                    'player_id' => $player->id,
                    'country_code' => 'CA',
                    'activity_date' => $secondDate,
                    'connections' => 1,
                ]);
                $this->assertDatabaseHas(MinecraftPlayerIp::tableName(), [
                    'player_id' => $player->id,
                    'ip' => '8.8.8.8',
                    'times_connected' => 2,
                ]);
                $this->assertDatabaseHas(MinecraftPlayerIp::tableName(), [
                    'player_id' => $player->id,
                    'ip' => '1.1.1.1',
                    'times_connected' => 1,
                ]);
                expect(DB::table('minecraft_player_country_activity')->count())->toBe(2);
            });
        });

        it('skips country activity when an IP has no resolvable country', function () {
            $player = MinecraftPlayer::factory()->create();
            $countryLookup = Mockery::mock(GeoIpCountryLookup::class);
            $countryLookup->shouldReceive('lookup')
                ->with('9.9.9.9')
                ->once()
                ->andReturnNull();
            $this->app->instance(GeoIpCountryLookup::class, $countryLookup);

            $this->withServerToken()
                ->postJson('http://api.localhost/v3/server/connection/authorize', [
                    'uuid' => $player->uuid,
                    'ip' => '9.9.9.9',
                ])
                ->assertOk();

            $this->assertDatabaseHas(MinecraftPlayerIp::tableName(), [
                'player_id' => $player->id,
                'ip' => '9.9.9.9',
                'times_connected' => 1,
            ]);
            expect(DB::table('minecraft_player_country_activity')->count())->toBe(0);
        });

        it('does not fail authentication when the local GeoIP database is unavailable', function () {
            config([
                'services.geoip.country_database' => storage_path('framework/testing/missing-country-database.mmdb'),
            ]);
            Log::spy();

            $player = MinecraftPlayer::factory()->create();

            $this->withServerToken()
                ->postJson('http://api.localhost/v3/server/connection/authorize', [
                    'uuid' => $player->uuid,
                    'ip' => '8.8.8.8',
                ])
                ->assertOk();

            $this->assertDatabaseHas(MinecraftPlayerIp::tableName(), [
                'player_id' => $player->id,
                'ip' => '8.8.8.8',
                'times_connected' => 1,
            ]);
            expect(DB::table('minecraft_player_country_activity')->count())->toBe(0);
            Log::shouldHaveReceived('warning')->once();
        });
    });
});
