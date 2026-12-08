<?php

use App\Domains\SecurityAlerts\Data\SecurityAlertSeverity;
use App\Domains\SecurityAlerts\Notifications\SecurityAlertCreatedNotification;
use App\Models\ItemContentAudit;
use App\Models\SecurityAlert;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

it('creates and groups a staff alert while moderation monitoring finds issues', function () {
    $this->travelTo('2026-12-08 14:00:00');
    config(['discord.webhook_security_alert_channel' => 'https://discord.example.test/security-alerts']);
    Notification::fake();

    $audit = ItemContentAudit::factory()->create([
        'created_at' => now()->subMinutes(20),
        'updated_at' => now()->subMinutes(20),
    ]);
    DB::table('item_content_moderation_outbox')->insert([
        'audit_id' => $audit->id,
        'status' => 'pending',
        'attempt_count' => 0,
        'next_attempt_at' => now()->subMinutes(20),
        'created_at' => now()->subMinutes(20),
        'updated_at' => now()->subMinutes(20),
    ]);
    $dispatchedAudit = ItemContentAudit::factory()->create();
    DB::table('item_content_moderation_outbox')->insert([
        'audit_id' => $dispatchedAudit->id,
        'status' => 'processing',
        'attempt_count' => 1,
        'next_attempt_at' => now()->subMinutes(20),
        'dispatched_at' => now()->subMinutes(20),
        'processing_started_at' => null,
        'created_at' => now()->subMinutes(20),
        'updated_at' => now()->subMinutes(20),
    ]);

    Artisan::call('item-content-audits:monitor');
    Artisan::call('item-content-audits:monitor');

    $alert = SecurityAlert::query()->firstOrFail();

    expect($alert->type)->toBe('system.item_content_moderation')
        ->and($alert->detector)->toBe('item_content.monitor')
        ->and($alert->severity)->toBe(SecurityAlertSeverity::HIGH)
        ->and($alert->evidence['metrics']['Pending scans older than threshold'])->toBe(1)
        ->and($alert->evidence['metrics']['Dispatched scans not started before timeout'])->toBe(1)
        ->and($alert->fresh()->occurrence_count)->toBe(2);
    $this->assertDatabaseCount('security_alerts', 1);
    Notification::assertSentToTimes($alert, SecurityAlertCreatedNotification::class, 1);
});

it('does not create a staff alert when moderation monitoring finds no issues', function () {
    Notification::fake();

    Artisan::call('item-content-audits:monitor');

    $this->assertDatabaseCount('security_alerts', 0);
    Notification::assertNothingSent();
});
