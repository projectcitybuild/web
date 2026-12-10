<?php

use App\Domains\Permissions\WebReviewPermission;
use App\Domains\SecurityAlerts\Data\SecurityAlertResolutionReason;
use App\Domains\SecurityAlerts\Notifications\SecurityAlertResolvedNotification;
use App\Http\Routes\RoutesWebAdmin;
use App\Models\Account;
use App\Models\ItemContentAudit;
use App\Models\ItemContentVersion;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SecurityAlert;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

function createSecurityAlertReviewer(array $permissions): Account
{
    $account = Account::factory()->hasFinishedTotp()->create();
    $role = Role::factory()->staff()->create();
    $permissionIds = collect($permissions)
        ->map(fn (WebReviewPermission $permission): int => Permission::create([
            'name' => $permission->value,
        ])->id);

    $account->roles()->attach($role->id);
    $role->permissions()->attach($permissionIds);

    return $account;
}

it('filters and displays security alerts for authorized reviewers', function () {
    config(['inertia.ssr.enabled' => false]);
    $reviewer = createSecurityAlertReviewer([WebReviewPermission::SECURITY_ALERTS_VIEW]);
    $matchingAlert = SecurityAlert::factory()->create([
        'player_name' => 'ExamplePlayer',
        'severity' => 'critical',
    ]);
    SecurityAlert::factory()->create([
        'player_name' => 'OtherPlayer',
        'severity' => 'low',
    ]);

    $this->actingAs($reviewer)
        ->get(route(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_INDEX, ['severity' => 'critical', 'player' => 'Example']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('SecurityAlerts/SecurityAlertList')
            ->where('alerts.total', 1)
            ->where('alerts.data.0.id', $matchingAlert->id)
            ->where('filters.severity', 'critical')
            ->where('filters.player', 'Example')
        );

    $this->actingAs($reviewer)
        ->get(route(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_SHOW, $matchingAlert))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('SecurityAlerts/SecurityAlertShow')
            ->where('alert.id', $matchingAlert->id)
            ->where('alert.evidence.findings', [])
            ->where('canUpdate', false)
        );
});

it('shows retained item content and the players associated with its alert', function () {
    config(['inertia.ssr.enabled' => false]);
    $reviewer = createSecurityAlertReviewer([WebReviewPermission::SECURITY_ALERTS_VIEW]);
    $version = ItemContentVersion::factory()->create([
        'content' => 'Original moderation evidence',
        'content_hash' => hash('sha256', 'Original moderation evidence'),
        'scan_status' => 'flagged',
        'severity' => 'high',
        'occurrence_count' => 2,
    ]);
    foreach ([
        ['123e4567-e89b-12d3-a456-426614174000', 'FirstPlayer'],
        ['123e4567-e89b-12d3-a456-426614174001', 'SecondPlayer'],
    ] as [$playerUuid, $playerName]) {
        ItemContentAudit::query()->create([
            'id' => (string) Str::uuid(),
            'server_id' => $version->server_id,
            'event_id' => (string) Str::uuid(),
            'occurred_at' => now(),
            'content_version_id' => $version->id,
            'object_type' => 'book',
            'player_uuid' => $playerUuid,
            'player_name' => $playerName,
            'metadata' => ['page_count' => 1],
        ]);
    }

    $alert = SecurityAlert::factory()->create([
        'type' => 'minecraft.content_moderation',
        'detector' => 'item_content.blasp',
        'evidence' => [
            'content_version_id' => $version->id,
            'findings' => [],
        ],
    ]);

    $this->actingAs($reviewer)
        ->get(route(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_SHOW, $alert))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('alert.evidence.item_content.content', 'Original moderation evidence')
            ->where('alert.evidence.item_content.occurrence_count', 2)
            ->where('alert.evidence.item_content.players.0.name', 'FirstPlayer')
            ->where('alert.evidence.item_content.players.1.name', 'SecondPlayer')
            ->where('alert.evidence.item_content.players_truncated', false)
        );
});

it('shares the count of active security alerts with reviewers', function () {
    config(['inertia.ssr.enabled' => false]);
    $reviewer = createSecurityAlertReviewer([WebReviewPermission::SECURITY_ALERTS_VIEW]);
    SecurityAlert::factory()->create(['status' => 'open']);
    SecurityAlert::factory()->create(['status' => 'investigating']);
    SecurityAlert::factory()->create(['status' => 'closed']);

    $this->actingAs($reviewer)
        ->get(route(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_INDEX))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('pending_security_alerts', 2)
        );
});

it('marks only internal notes authored by the reviewer in the alert history', function () {
    config(['inertia.ssr.enabled' => false]);
    $reviewer = createSecurityAlertReviewer([
        WebReviewPermission::SECURITY_ALERTS_VIEW,
        WebReviewPermission::SECURITY_ALERTS_UPDATE,
    ]);
    $otherReviewer = Account::factory()->hasFinishedTotp()->create();
    $alert = SecurityAlert::factory()->create();
    $ownNote = $alert->activities()->create([
        'account_id' => $reviewer->id,
        'action' => 'note_added',
        'note' => 'My note.',
        'created_at' => now()->subMinute(),
    ]);
    $otherNote = $alert->activities()->create([
        'account_id' => $otherReviewer->id,
        'action' => 'note_added',
        'note' => "Someone else's note.",
        'created_at' => now(),
    ]);

    $this->actingAs($reviewer)
        ->get(route(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_SHOW, $alert))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('alert.activities.0.id', $otherNote->id)
            ->where('alert.activities.0.is_own', false)
            ->where('alert.activities.1.id', $ownNote->id)
            ->where('alert.activities.1.is_own', true)
        );
});

it('requires the update permission for staff actions', function () {
    $reviewer = createSecurityAlertReviewer([WebReviewPermission::SECURITY_ALERTS_VIEW]);
    $alert = SecurityAlert::factory()->create();
    $note = $alert->activities()->create([
        'account_id' => $reviewer->id,
        'action' => 'note_added',
        'note' => 'Private note.',
    ]);

    $this->actingAs($reviewer)
        ->postJson(route(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_ASSIGN_SELF, $alert))
        ->assertForbidden();

    $this->deleteJson(route(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_NOTES_DESTROY, [$alert, $note]))
        ->assertForbidden();

    $this->assertDatabaseMissing('security_alert_activities', [
        'security_alert_id' => $alert->id,
        'action' => 'assigned',
    ]);
    $this->assertDatabaseHas('security_alert_activities', [
        'id' => $note->id,
        'note' => 'Private note.',
    ]);
});

it('allows reviewers to delete their own internal notes', function () {
    $reviewer = createSecurityAlertReviewer([
        WebReviewPermission::SECURITY_ALERTS_VIEW,
        WebReviewPermission::SECURITY_ALERTS_UPDATE,
    ]);
    $alert = SecurityAlert::factory()->create();
    $note = $alert->activities()->create([
        'account_id' => $reviewer->id,
        'action' => 'note_added',
        'note' => 'Private note.',
    ]);

    $this->actingAs($reviewer)
        ->delete(route(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_NOTES_DESTROY, [$alert, $note]))
        ->assertRedirect(route(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_SHOW, $alert));

    $this->assertDatabaseMissing('security_alert_activities', [
        'id' => $note->id,
    ]);
});

it('returns 404 when reviewers try to delete another reviewers internal note', function () {
    $reviewer = createSecurityAlertReviewer([
        WebReviewPermission::SECURITY_ALERTS_VIEW,
        WebReviewPermission::SECURITY_ALERTS_UPDATE,
    ]);
    $author = Account::factory()->hasFinishedTotp()->create();
    $alert = SecurityAlert::factory()->create();
    $note = $alert->activities()->create([
        'account_id' => $author->id,
        'action' => 'note_added',
        'note' => 'Private note.',
    ]);

    $this->actingAs($reviewer)
        ->delete(route(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_NOTES_DESTROY, [$alert, $note]))
        ->assertNotFound();

    $this->assertDatabaseHas('security_alert_activities', [
        'id' => $note->id,
        'note' => 'Private note.',
    ]);
});

it('returns 404 when reviewers try to delete an activity that is not a note', function () {
    $reviewer = createSecurityAlertReviewer([
        WebReviewPermission::SECURITY_ALERTS_VIEW,
        WebReviewPermission::SECURITY_ALERTS_UPDATE,
    ]);
    $alert = SecurityAlert::factory()->create();
    $activity = $alert->activities()->create([
        'account_id' => $reviewer->id,
        'action' => 'assigned',
        'metadata' => ['assigned_to' => $reviewer->id],
    ]);

    $this->actingAs($reviewer)
        ->delete(route(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_NOTES_DESTROY, [$alert, $activity]))
        ->assertNotFound();

    $this->assertDatabaseHas('security_alert_activities', [
        'id' => $activity->id,
        'action' => 'assigned',
    ]);
});

it('returns 404 when a note belongs to a different security alert', function () {
    $reviewer = createSecurityAlertReviewer([
        WebReviewPermission::SECURITY_ALERTS_VIEW,
        WebReviewPermission::SECURITY_ALERTS_UPDATE,
    ]);
    $alert = SecurityAlert::factory()->create();
    $otherAlert = SecurityAlert::factory()->create();
    $note = $otherAlert->activities()->create([
        'account_id' => $reviewer->id,
        'action' => 'note_added',
        'note' => 'Private note.',
    ]);

    $this->actingAs($reviewer)
        ->delete(route(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_NOTES_DESTROY, [$alert, $note]))
        ->assertNotFound();

    $this->assertDatabaseHas('security_alert_activities', [
        'id' => $note->id,
        'note' => 'Private note.',
    ]);
});

it('records assignments, notes, closure reasons, and reopening in the investigation history', function () {
    $reviewer = createSecurityAlertReviewer([
        WebReviewPermission::SECURITY_ALERTS_VIEW,
        WebReviewPermission::SECURITY_ALERTS_UPDATE,
    ]);
    $alert = SecurityAlert::factory()->create();

    $this->actingAs($reviewer)
        ->post(route(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_ASSIGN_SELF, $alert))
        ->assertRedirect(route(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_SHOW, $alert));
    $this->assertDatabaseHas('security_alerts', [
        'id' => $alert->id,
        'assigned_to' => $reviewer->id,
    ]);
    $this->assertDatabaseHas('security_alert_activities', [
        'security_alert_id' => $alert->id,
        'account_id' => $reviewer->id,
        'action' => 'assigned',
    ]);

    $this->post(route(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_INVESTIGATE, $alert))
        ->assertRedirect(route(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_SHOW, $alert));
    $this->assertDatabaseHas('security_alerts', [
        'id' => $alert->id,
        'status' => 'investigating',
    ]);

    $this->delete(route(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_UNASSIGN, $alert))
        ->assertRedirect(route(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_SHOW, $alert));
    $this->assertDatabaseHas('security_alerts', [
        'id' => $alert->id,
        'assigned_to' => null,
    ]);

    $this->post(route(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_NOTES_STORE, $alert), [
        'note' => 'Checking the original item metadata.',
    ])->assertRedirect(route(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_SHOW, $alert));

    $this->postJson(route(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_CLOSE, $alert), [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['resolution_reason']);

    $this->post(route(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_CLOSE, $alert), [
        'resolution_reason' => SecurityAlertResolutionReason::FALSE_POSITIVE->value,
    ])->assertRedirect(route(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_SHOW, $alert));
    $this->assertDatabaseHas('security_alerts', [
        'id' => $alert->id,
        'status' => 'closed',
        'resolution_reason' => SecurityAlertResolutionReason::FALSE_POSITIVE->value,
        'closed_by' => $reviewer->id,
    ]);

    $this->post(route(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_REOPEN, $alert))
        ->assertRedirect(route(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_SHOW, $alert));
    $this->assertDatabaseHas('security_alerts', [
        'id' => $alert->id,
        'status' => 'open',
        'resolution_reason' => null,
        'closed_at' => null,
    ]);
    $this->assertDatabaseHas('security_alert_activities', [
        'security_alert_id' => $alert->id,
        'action' => 'note_added',
        'note' => 'Checking the original item metadata.',
    ]);
    $this->assertDatabaseHas('security_alert_activities', [
        'security_alert_id' => $alert->id,
        'action' => 'closed',
    ]);
    $this->assertDatabaseHas('security_alert_activities', [
        'security_alert_id' => $alert->id,
        'action' => 'reopened',
    ]);
});

it('sends a Discord notification after a security alert is resolved', function () {
    Notification::fake();
    config(['discord.webhook_security_alert_channel' => 'https://discord.example.test/security-alerts']);

    $reviewer = createSecurityAlertReviewer([
        WebReviewPermission::SECURITY_ALERTS_VIEW,
        WebReviewPermission::SECURITY_ALERTS_UPDATE,
    ]);
    $alert = SecurityAlert::factory()->create(['severity' => 'low']);

    $this->actingAs($reviewer)
        ->post(route(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_CLOSE, $alert), [
            'resolution_reason' => 'invalid',
        ])
        ->assertSessionHasErrors(['resolution_reason']);

    $this->actingAs($reviewer)
        ->post(route(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_CLOSE, $alert), [
            'resolution_reason' => SecurityAlertResolutionReason::FALSE_POSITIVE->value,
        ])
        ->assertRedirect(route(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_SHOW, $alert));

    $this->assertDatabaseHas('security_alerts', [
        'id' => $alert->id,
        'status' => 'closed',
        'resolution_reason' => SecurityAlertResolutionReason::FALSE_POSITIVE->value,
    ]);
    Notification::assertSentToTimes($alert, SecurityAlertResolvedNotification::class, 1);
});

it('does not reactivate the deduplication key when reopening an alert that a newer alert already holds', function () {
    $reviewer = createSecurityAlertReviewer([
        WebReviewPermission::SECURITY_ALERTS_VIEW,
        WebReviewPermission::SECURITY_ALERTS_UPDATE,
    ]);
    $closedAlert = SecurityAlert::factory()->create([
        'deduplication_key' => 'shared-key',
        'active_deduplication_key' => null,
        'status' => 'closed',
        'closed_at' => now(),
        'closed_by' => $reviewer->id,
        'resolution_reason' => SecurityAlertResolutionReason::FALSE_POSITIVE->value,
    ]);
    SecurityAlert::factory()->create([
        'deduplication_key' => 'shared-key',
        'active_deduplication_key' => 'shared-key',
        'status' => 'open',
    ]);

    $this->actingAs($reviewer)
        ->post(route(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_REOPEN, $closedAlert))
        ->assertRedirect(route(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_SHOW, $closedAlert));

    $this->assertDatabaseHas('security_alerts', [
        'id' => $closedAlert->id,
        'status' => 'open',
        'active_deduplication_key' => null,
    ]);
});

it('records closure without a Discord notification when no security alert channel is configured', function () {
    Notification::fake();
    config(['discord.webhook_security_alert_channel' => null]);

    $reviewer = createSecurityAlertReviewer([
        WebReviewPermission::SECURITY_ALERTS_VIEW,
        WebReviewPermission::SECURITY_ALERTS_UPDATE,
    ]);
    $alert = SecurityAlert::factory()->create();

    $this->actingAs($reviewer)
        ->post(route(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_CLOSE, $alert), [
            'resolution_reason' => SecurityAlertResolutionReason::FALSE_POSITIVE->value,
        ])
        ->assertRedirect(route(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_SHOW, $alert));

    $this->assertDatabaseHas('security_alerts', [
        'id' => $alert->id,
        'status' => 'closed',
    ]);
    $this->assertDatabaseHas('security_alert_activities', [
        'security_alert_id' => $alert->id,
        'action' => 'closed',
    ]);
    Notification::assertNothingSent();
});
