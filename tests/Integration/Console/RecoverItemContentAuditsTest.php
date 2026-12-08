<?php

use App\Domains\ItemContentModeration\Jobs\ScanItemContentAuditJob;
use App\Models\ItemContentAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

it('requeues and dispatches pending scans without requeueing failed scans', function () {
    $this->travelTo('2026-12-08 14:00:00');
    Queue::fake([ScanItemContentAuditJob::class]);

    $pendingAudit = ItemContentAudit::factory()->create();
    $failedAudit = ItemContentAudit::factory()->create();
    DB::table('item_content_moderation_outbox')->insert([
        [
            'audit_id' => $pendingAudit->id,
            'status' => 'pending',
            'attempt_count' => 1,
            'next_attempt_at' => now()->addHour(),
            'created_at' => now(),
            'updated_at' => now(),
        ],
        [
            'audit_id' => $failedAudit->id,
            'status' => 'failed',
            'attempt_count' => 3,
            'next_attempt_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ],
    ]);

    $this->artisan('item-content-audits:recover')->assertSuccessful();

    $this->assertDatabaseHas('item_content_moderation_outbox', [
        'audit_id' => $pendingAudit->id,
        'status' => 'processing',
        'attempt_count' => 2,
    ]);
    $this->assertDatabaseHas('item_content_moderation_outbox', [
        'audit_id' => $failedAudit->id,
        'status' => 'failed',
        'attempt_count' => 3,
    ]);
    Queue::assertPushed(ScanItemContentAuditJob::class, 1);
});

it('requeues failed scans when the failed option is supplied', function () {
    $this->travelTo('2026-12-08 14:00:00');
    Queue::fake([ScanItemContentAuditJob::class]);

    $failedAudit = ItemContentAudit::factory()->create();
    DB::table('item_content_moderation_outbox')->insert([
        'audit_id' => $failedAudit->id,
        'status' => 'failed',
        'attempt_count' => 3,
        'next_attempt_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->artisan('item-content-audits:recover', ['--failed' => true])
        ->assertSuccessful();

    $this->assertDatabaseHas('item_content_moderation_outbox', [
        'audit_id' => $failedAudit->id,
        'status' => 'processing',
        'attempt_count' => 1,
    ]);
    Queue::assertPushed(ScanItemContentAuditJob::class, 1);
});
