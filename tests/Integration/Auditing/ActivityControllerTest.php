<?php

use App\Http\Routes\RoutesWebAdmin;
use App\Models\Account;
use App\Models\Audit;
use App\Models\MinecraftPlayer;
use App\Models\PlayerOpElevation;
use App\Models\Server;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config([
        'audit.console' => true,
        'inertia.ssr.enabled' => false,
    ]);
});

it('renders audit records in the auditing application', function () {
    $this->actingAs($this->adminAccount());
    $server = Server::factory()->create(['name' => 'Audited Server']);
    $audit = $server->audits()->where('event', 'created')->firstOrFail();

    $this->get(route(RoutesWebAdmin::AUDITING_INDEX, [
        'auditable_type' => $audit->auditable_type,
        'audit_event' => 'created',
    ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Activity/AuditList')
            ->where('filters.auditable_type', $audit->auditable_type)
            ->where('filters.audit_event', 'created')
            ->where('audits.data.0.id', $audit->id)
            ->where('audits.data.0.action', 'Server created')
            ->where('audits.data.0.subject', 'Server #'.$server->id)
            ->where('audits.data.0.showUrl', route(RoutesWebAdmin::AUDITING_ACTIVITY_AUDIT_SHOW, $audit))
        );
});

it('renders player operator elevations with duration details', function () {
    $this->actingAs($this->adminAccount());
    $this->travelTo('2026-07-14 12:00:00');

    $activePlayer = MinecraftPlayer::factory()->create(['alias' => 'Active Player']);
    $endedPlayer = MinecraftPlayer::factory()->create(['alias' => 'Ended Player']);

    PlayerOpElevation::create([
        'player_id' => $endedPlayer->id,
        'reason' => 'Finished maintenance',
        'started_at' => now()->subDay(),
        'ended_at' => now()->subHours(20),
    ]);

    PlayerOpElevation::create([
        'player_id' => $activePlayer->id,
        'reason' => 'Current maintenance',
        'started_at' => now()->subHour(),
        'ended_at' => now()->addHour(),
    ]);

    $this->get(route(RoutesWebAdmin::AUDITING_OP_ELEVATIONS_INDEX))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('OpElevations/OpElevationList')
            ->where('elevations.data.0.player.alias', 'Active Player')
            ->where('elevations.data.0.player.id', $activePlayer->id)
            ->where('elevations.data.0.reason', 'Current maintenance')
            ->where('elevations.data.0.startedAt', '2026-07-14T11:00:00+00:00')
            ->where('elevations.data.0.endedAt', '2026-07-14T13:00:00+00:00')
            ->where('elevations.data.0.isActive', true)
            ->where('elevations.data.1.player.alias', 'Ended Player')
            ->where('elevations.data.1.player.id', $endedPlayer->id)
            ->where('elevations.data.1.reason', 'Finished maintenance')
            ->where('elevations.data.1.isActive', false)
        );
});

it('shows audit changes to administrators', function () {
    $this->actingAs($this->adminAccount());
    $server = Server::factory()->create(['name' => 'Audited Server']);
    $audit = $server->audits()->where('event', 'created')->firstOrFail();

    $this->get(route(RoutesWebAdmin::AUDITING_ACTIVITY_AUDIT_SHOW, $audit))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Activity/AuditShow')
            ->where('audit.id', $audit->id)
            ->where('audit.event', 'created')
            ->where('audit.subject.text', 'Audited Server')
            ->where('audit.changes', fn ($changes) => collect($changes)->contains(fn ($change) => $change['attribute'] === 'name'
                && $change['newValue']['text'] === 'Audited Server'))
        );
});

it('renders array audit entries to administrators', function () {
    $this->actingAs($this->adminAccount());
    $account = Account::factory()->create();
    $audit = Audit::create([
        'event' => 'updated',
        'auditable_type' => 'account',
        'auditable_id' => $account->id,
        'old_values' => ['role_names' => ['member', 'builder']],
        'new_values' => ['role_names' => ['member', 'admin']],
    ]);

    $this->get(route(RoutesWebAdmin::AUDITING_ACTIVITY_AUDIT_SHOW, $audit))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Activity/AuditShow')
            ->where('audit.changes.0.oldEntries', [
                ['state' => 'kept', 'text' => 'member'],
                ['state' => 'removed', 'text' => 'builder'],
            ])
            ->where('audit.changes.0.newEntries', [
                ['state' => 'kept', 'text' => 'member'],
                ['state' => 'added', 'text' => 'admin'],
            ])
        );
});

it('forbids non-admins from accessing the auditing area', function () {
    $audit = Audit::create([
        'event' => 'created',
        'auditable_type' => Server::class,
        'auditable_id' => 999,
        'old_values' => [],
        'new_values' => [],
    ]);

    $this->actingAs(Account::factory()->create())
        ->get(route(RoutesWebAdmin::AUDITING_INDEX))
        ->assertForbidden();

    $this->actingAs(Account::factory()->create())
        ->get(route(RoutesWebAdmin::AUDITING_ACTIVITY_AUDIT_SHOW, $audit))
        ->assertForbidden();

    $this->actingAs(Account::factory()->create())
        ->get(route(RoutesWebAdmin::AUDITING_OP_ELEVATIONS_INDEX))
        ->assertForbidden();
});

it('includes recent audit records in the management overview', function () {
    $this->travelTo('2026-01-01 12:00:00');

    $account = $this->adminAccount();
    $player = MinecraftPlayer::factory()->create(['account_id' => $account->id]);
    $this->actingAs($account);
    $server = Server::factory()->create(['name' => 'Recent Audited Server']);
    $audit = $server->audits()->where('event', 'created')->firstOrFail();

    $this->get(route(RoutesWebAdmin::MANAGE_INDEX))
        ->assertInertia(fn (Assert $page) => $page
            ->component('Home')
            ->where('recentActivities.0', [
                'id' => 'audit-'.$audit->id,
                'actor' => $account->username,
                'avatarUuid' => $player->uuid,
                'action' => 'Server created',
                'event' => 'created',
                'subject' => 'Server #'.$server->id,
                'createdAt' => $audit->created_at->toIso8601String(),
                'when' => '0s ago',
            ])
            ->where('activityUrl', route(RoutesWebAdmin::AUDITING_INDEX))
        );
});
