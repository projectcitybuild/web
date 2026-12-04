<?php

use App\Domains\Permissions\WebReviewPermission;
use App\Domains\SecurityAlerts\Data\SecurityAlertResolutionReason;
use App\Models\Account;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SecurityAlert;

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
        ->get(route('review.security-alerts.index', ['severity' => 'critical', 'player' => 'Example']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('SecurityAlerts/SecurityAlertList')
            ->where('alerts.total', 1)
            ->where('alerts.data.0.id', $matchingAlert->id)
            ->where('filters.severity', 'critical')
            ->where('filters.player', 'Example')
        );

    $this->actingAs($reviewer)
        ->get(route('review.security-alerts.show', $matchingAlert))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('SecurityAlerts/SecurityAlertShow')
            ->where('alert.id', $matchingAlert->id)
            ->where('alert.evidence.findings', [])
            ->where('canUpdate', false)
        );
});

it('shares the count of active security alerts with reviewers', function () {
    config(['inertia.ssr.enabled' => false]);
    $reviewer = createSecurityAlertReviewer([WebReviewPermission::SECURITY_ALERTS_VIEW]);
    SecurityAlert::factory()->create(['status' => 'open']);
    SecurityAlert::factory()->create(['status' => 'investigating']);
    SecurityAlert::factory()->create(['status' => 'closed']);

    $this->actingAs($reviewer)
        ->get(route('review.security-alerts.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('pending_security_alerts', 2)
        );
});

it('requires the update permission for staff actions', function () {
    $reviewer = createSecurityAlertReviewer([WebReviewPermission::SECURITY_ALERTS_VIEW]);
    $alert = SecurityAlert::factory()->create();

    $this->actingAs($reviewer)
        ->postJson(route('review.security-alerts.assign-self', $alert))
        ->assertForbidden();

    $this->assertDatabaseMissing('security_alert_activities', [
        'security_alert_id' => $alert->id,
    ]);
});

it('records assignments, notes, closure reasons, and reopening in the investigation history', function () {
    $reviewer = createSecurityAlertReviewer([
        WebReviewPermission::SECURITY_ALERTS_VIEW,
        WebReviewPermission::SECURITY_ALERTS_UPDATE,
    ]);
    $alert = SecurityAlert::factory()->create();

    $this->actingAs($reviewer)
        ->post(route('review.security-alerts.assign-self', $alert))
        ->assertRedirect(route('review.security-alerts.show', $alert));
    $this->assertDatabaseHas('security_alerts', [
        'id' => $alert->id,
        'assigned_to' => $reviewer->id,
    ]);
    $this->assertDatabaseHas('security_alert_activities', [
        'security_alert_id' => $alert->id,
        'account_id' => $reviewer->id,
        'action' => 'assigned',
    ]);

    $this->post(route('review.security-alerts.investigate', $alert))
        ->assertRedirect(route('review.security-alerts.show', $alert));
    $this->assertDatabaseHas('security_alerts', [
        'id' => $alert->id,
        'status' => 'investigating',
    ]);

    $this->delete(route('review.security-alerts.unassign', $alert))
        ->assertRedirect(route('review.security-alerts.show', $alert));
    $this->assertDatabaseHas('security_alerts', [
        'id' => $alert->id,
        'assigned_to' => null,
    ]);

    $this->post(route('review.security-alerts.notes.store', $alert), [
        'note' => 'Checking the original item metadata.',
    ])->assertRedirect(route('review.security-alerts.show', $alert));

    $this->postJson(route('review.security-alerts.close', $alert), [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['resolution_reason']);

    $this->post(route('review.security-alerts.close', $alert), [
        'resolution_reason' => SecurityAlertResolutionReason::FALSE_POSITIVE->value,
    ])->assertRedirect(route('review.security-alerts.show', $alert));
    $this->assertDatabaseHas('security_alerts', [
        'id' => $alert->id,
        'status' => 'closed',
        'resolution_reason' => SecurityAlertResolutionReason::FALSE_POSITIVE->value,
        'closed_by' => $reviewer->id,
    ]);

    $this->post(route('review.security-alerts.reopen', $alert))
        ->assertRedirect(route('review.security-alerts.show', $alert));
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
