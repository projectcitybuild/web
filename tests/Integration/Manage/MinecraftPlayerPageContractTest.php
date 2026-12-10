<?php

use App\Domains\Permissions\WebManagePermission;
use App\Http\Routes\RoutesWebAdmin;
use App\Models\Account;
use App\Models\MinecraftPlayer;
use App\Models\MinecraftPlayerSession;
use App\Models\Server;
use Illuminate\Testing\Fluent\AssertableJson as Assert;
use Tests\Support\StaffAccountFactory;

uses(StaffAccountFactory::class);

it('serializes player list, show, and edit pages through the player DTO', function () {
    config(['inertia.ssr.enabled' => false]);

    $manager = $this->createStaffAccountWithPermissions([
        WebManagePermission::PLAYERS_VIEW->value,
        WebManagePermission::PLAYERS_EDIT->value,
    ]);
    $account = Account::factory()->create(['username' => 'contract-player-account']);
    $player = MinecraftPlayer::factory()->create([
        'alias' => 'ContractPlayer',
        'account_id' => $account->id,
        'created_at' => now()->addYear(),
    ]);
    $player->votes()->createMany([
        [
            'event_id' => 'ab60d4c2-0878-4d12-8d55-7a9af053c9dc',
            'service_name' => 'ExampleVoteSite',
            'address' => '203.0.113.10',
            'source_timestamp' => 1764093600000,
            'voted_at' => '2026-11-25 03:20:00',
        ],
        [
            'event_id' => '8cd7ca75-6d3e-4e27-a8bf-6f7a6ce7b277',
            'service_name' => 'ExampleVoteSite',
            'address' => '203.0.113.10',
            'source_timestamp' => 1764097200000,
            'voted_at' => '2026-11-25 04:20:00',
        ],
    ]);

    $this->actingAs($manager)
        ->get(route(RoutesWebAdmin::MANAGE_PLAYERS_SHOW, $player))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Players/PlayerShow')
            ->where('player.id', $player->id)
            ->where('player.alias', 'ContractPlayer')
            ->where('player.connection_flagged', false)
            ->where('player.votes_count', 2)
            ->where('player.account.username', 'contract-player-account')
        );

    $this->get(route(RoutesWebAdmin::MANAGE_PLAYERS_EDIT, $player))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Players/PlayerEdit')
            ->where('player.id', $player->id)
            ->where('player.uuid', $player->uuid)
        );

    $version = $this->actingAs($manager)
        ->withHeader('X-Inertia', 'true')
        ->get(route(RoutesWebAdmin::MANAGE_PLAYERS_INDEX))
        ->headers->get('X-Inertia-Version');

    $this->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => $version,
        'X-Inertia-Partial-Component' => 'Players/PlayerList',
        'X-Inertia-Partial-Data' => 'players',
    ])
        ->get(route(RoutesWebAdmin::MANAGE_PLAYERS_INDEX))
        ->assertOk()
        ->assertJsonPath('props.players.data.0.id', $player->id)
        ->assertJsonMissingPath('props.players.data.0.votes_count')
        ->assertJsonPath('props.players.data.0.account.username', 'contract-player-account');
});

it('shows zero votes for a player without vote history', function () {
    config(['inertia.ssr.enabled' => false]);

    $manager = $this->createStaffAccountWithPermissions([WebManagePermission::PLAYERS_VIEW->value]);
    $player = MinecraftPlayer::factory()->create();

    $this->actingAs($manager)
        ->get(route(RoutesWebAdmin::MANAGE_PLAYERS_SHOW, $player))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('player.votes_count', 0)
        );
});

it('updates a player linked to an account', function () {
    $manager = $this->createStaffAccountWithPermissions([WebManagePermission::PLAYERS_EDIT->value]);
    $account = Account::factory()->create();
    $player = MinecraftPlayer::factory()->create();

    $this->actingAs($manager)
        ->put(route(RoutesWebAdmin::MANAGE_PLAYERS_UPDATE, $player), [
            'uuid' => $player->uuid,
            'alias' => $player->alias,
            'nickname' => null,
            'account_id' => $account->id,
        ])
        ->assertRedirect(route(RoutesWebAdmin::MANAGE_PLAYERS_SHOW, $player));

    expect($player->fresh()->account_id)->toBe($account->id);
});

it('allows staff with player edit permission to enable and disable connection alerts', function () {
    $manager = $this->createStaffAccountWithPermissions([WebManagePermission::PLAYERS_EDIT->value]);
    $player = MinecraftPlayer::factory()->create();
    $url = '/manage/players/'.$player->id.'/connection-flagged';

    $this->actingAs($manager)
        ->patchJson($url, ['connection_flagged' => true])
        ->assertOk()
        ->assertJson(['connection_flagged' => true]);
    expect($player->fresh()->connection_flagged)->toBeTrue();

    $this->actingAs($manager)
        ->patchJson($url, ['connection_flagged' => false])
        ->assertOk()
        ->assertJson(['connection_flagged' => false]);
    expect($player->fresh()->connection_flagged)->toBeFalse();
});

it('requires player edit permission and validates the connection alert flag', function () {
    $viewer = $this->createStaffAccountWithPermissions([WebManagePermission::PLAYERS_VIEW->value]);
    $player = MinecraftPlayer::factory()->create();
    $url = '/manage/players/'.$player->id.'/connection-flagged';

    $this->actingAs($viewer)
        ->patchJson($url, ['connection_flagged' => true])
        ->assertForbidden();

    $editor = $this->createStaffAccountWithPermissions([WebManagePermission::PLAYERS_EDIT->value]);
    foreach (['yes', null] as $value) {
        $this->actingAs($editor)
            ->patchJson($url, ['connection_flagged' => $value])
            ->assertUnprocessable()
            ->assertInvalid(['connection_flagged']);
    }

    expect($player->fresh()->connection_flagged)->toBeFalse();
});

it('lists sessions belonging to the requested player', function () {
    $manager = $this->createStaffAccountWithPermissions([WebManagePermission::PLAYERS_VIEW->value]);
    $player = MinecraftPlayer::factory()->create();
    $otherPlayer = MinecraftPlayer::factory()->create();
    $olderSession = MinecraftPlayerSession::create([
        'player_id' => $player->id,
        'seconds' => 3600,
        'starts_at' => '2026-01-01 10:00:00',
        'ends_at' => '2026-01-01 11:00:00',
    ]);
    $newerSession = MinecraftPlayerSession::create([
        'player_id' => $player->id,
        'seconds' => 600,
        'starts_at' => '2026-01-02 10:00:00',
        'ends_at' => '2026-01-02 10:10:00',
    ]);

    MinecraftPlayerSession::create([
        'player_id' => $otherPlayer->id,
        'seconds' => 1200,
        'starts_at' => '2026-01-03 10:00:00',
        'ends_at' => '2026-01-03 10:20:00',
    ]);

    $this->actingAs($manager)
        ->getJson('/manage/players/'.$player->id.'/sessions')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $newerSession->id)
        ->assertJsonPath('data.0.seconds', 600)
        ->assertJsonPath('data.1.id', $olderSession->id);

    $this->actingAs(Account::factory()->create())
        ->getJson('/manage/players/'.$player->id.'/sessions')
        ->assertForbidden();
});

it('lists audits performed by the linked account or made to the player', function () {
    config(['audit.console' => true]);

    $admin = $this->adminAccount();
    $playerAccount = Account::factory()->create();
    $player = MinecraftPlayer::factory()->for($playerAccount)->create();
    $auditToPlayer = $player->audits()->where('event', 'created')->firstOrFail();

    $this->actingAs($playerAccount);
    $serverCreatedByPlayer = Server::factory()->create(['name' => 'Created by player']);
    $auditByPlayer = $serverCreatedByPlayer->audits()->where('event', 'created')->firstOrFail();

    $this->actingAs(Account::factory()->create());
    $unrelatedServer = Server::factory()->create(['name' => 'Unrelated server']);
    $unrelatedAudit = $unrelatedServer->audits()->where('event', 'created')->firstOrFail();

    $this->actingAs($admin)
        ->getJson('/manage/players/'.$player->id.'/audits')
        ->assertOk()
        ->assertJsonFragment(['id' => $auditToPlayer->id])
        ->assertJsonFragment(['id' => $auditByPlayer->id])
        ->assertJsonMissing(['id' => $unrelatedAudit->id]);
});

it('forbids non-admins from viewing player audits', function () {
    $player = MinecraftPlayer::factory()->create();

    $this->actingAs(Account::factory()->create())
        ->getJson('/manage/players/'.$player->id.'/audits')
        ->assertForbidden();
});
