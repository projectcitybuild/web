<?php

namespace App\Domains\ItemContentModeration\Jobs;

use App\Domains\ItemContentModeration\Data\ItemContentScanStatus;
use App\Domains\ItemContentModeration\Services\ItemContentModerationService;
use App\Domains\SecurityAlerts\Data\SecurityAlertData;
use App\Domains\SecurityAlerts\Data\SecurityAlertSeverity;
use App\Domains\SecurityAlerts\Data\SecurityAlertStatus;
use App\Domains\SecurityAlerts\Services\SecurityAlertService;
use App\Models\ItemContentAudit;
use App\Models\ItemContentVersion;
use App\Models\SecurityAlert;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class ScanItemContentAuditJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;
    public array $backoff = [5, 30, 120];

    public function __construct(
        public string $auditId,
    ) {}

    public function handle(
        ItemContentModerationService $moderation,
        SecurityAlertService $securityAlerts,
    ): void {
        $findings = [];
        $severity = null;

        try {
            DB::transaction(function () use ($moderation, $securityAlerts, &$findings, &$severity): void {
                $audit = ItemContentAudit::query()
                    ->lockForUpdate()
                    ->findOrFail($this->auditId);
                if ($audit->security_alert_id !== null) {
                    return;
                }

                $version = ItemContentVersion::query()
                    ->lockForUpdate()
                    ->findOrFail($audit->content_version_id);

                if (in_array($version->scan_status, [
                    ItemContentScanStatus::CLEAN,
                    ItemContentScanStatus::FLAGGED,
                ], true)) {
                    $findings = $version->findings;
                    $severity = $version->severity;
                } else {
                    if ($version->content === null) {
                        throw new \LogicException('Pending item content is missing its original body.');
                    }

                    $findings = $moderation->scan($version->content);
                    $severity = $findings === [] ? null : $this->highestSeverity($findings);
                    $scanStatus = $findings === []
                        ? ItemContentScanStatus::CLEAN
                        : ItemContentScanStatus::FLAGGED;
                    $retentionKey = $scanStatus === ItemContentScanStatus::FLAGGED
                        ? 'flagged_content_days'
                        : 'clean_content_days';

                    $version->forceFill([
                        'scan_status' => $scanStatus,
                        'findings' => $findings,
                        'severity' => $severity,
                        'content_expires_at' => $version->last_seen_at->addDays(max(0, (int) config(
                            "item_content_moderation.retention.{$retentionKey}",
                            $scanStatus === ItemContentScanStatus::FLAGGED ? 180 : 14,
                        ))),
                    ])->save();
                }

                if ($version->scan_status !== ItemContentScanStatus::FLAGGED || $severity === null) {
                    return;
                }

                $alert = $securityAlerts->createOrGroup(
                    new SecurityAlertData(
                        eventId: $audit->event_id,
                        type: 'minecraft.content_moderation',
                        detector: 'item_content.blasp',
                        severity: $severity,
                        occurredAt: $audit->occurred_at->utc(),
                        playerUuid: $audit->player_uuid,
                        playerName: $audit->player_name,
                        title: 'Item content matched moderation rules',
                        description: 'Item content matched '.count($findings).' moderation rule(s).',
                        deduplicationKey: $this->activeDeduplicationKey($version)
                            ?? $this->deduplicationKey($version, $findings),
                        evidence: [
                            'audit_id' => $audit->id,
                            'content_version_id' => $version->id,
                            'content_hash' => $version->content_hash,
                            'content_type' => $version->content_type->value,
                            'findings' => $findings,
                        ],
                    ),
                );

                $audit->forceFill(['security_alert_id' => $alert->id])->save();
            });
        } catch (Throwable $exception) {
            $this->markScanFailed($findings, $severity);

            throw $exception;
        }
    }

    /**
     * @param  list<array{rule_identifier: string, category: string, severity: string, match_count: int}>  $findings
     */
    private function highestSeverity(array $findings): SecurityAlertSeverity
    {
        $severityRank = [
            SecurityAlertSeverity::LOW->value => 1,
            SecurityAlertSeverity::MEDIUM->value => 2,
            SecurityAlertSeverity::HIGH->value => 3,
            SecurityAlertSeverity::CRITICAL->value => 4,
        ];

        $highest = SecurityAlertSeverity::LOW;
        foreach ($findings as $finding) {
            $severity = SecurityAlertSeverity::from($finding['severity']);
            if ($severityRank[$severity->value] > $severityRank[$highest->value]) {
                $highest = $severity;
            }
        }

        return $highest;
    }

    /**
     * @param  list<array{rule_identifier: string, category: string, severity: string, match_count: int}>  $findings
     */
    private function deduplicationKey(ItemContentVersion $version, array $findings): string
    {
        $categories = array_values(array_unique(array_column($findings, 'category')));
        sort($categories, SORT_STRING);
        $categoryFingerprint = hash('sha256', implode(',', $categories));
        $contentFingerprint = hash(
            'sha256',
            $version->content_hash.':'.$version->content_type->value,
        );

        return 'item-content-moderation:'.$version->server_id.':'.$contentFingerprint.':'.$categoryFingerprint;
    }

    private function activeDeduplicationKey(ItemContentVersion $version): ?string
    {
        return SecurityAlert::query()
            ->whereIn(
                'id',
                $version->audits()
                    ->whereNotNull('security_alert_id')
                    ->select('security_alert_id'),
            )
            ->where('type', 'minecraft.content_moderation')
            ->whereIn('status', [
                SecurityAlertStatus::OPEN->value,
                SecurityAlertStatus::INVESTIGATING->value,
            ])
            ->whereNotNull('active_deduplication_key')
            ->orderBy('created_at')
            ->value('active_deduplication_key');
    }

    /**
     * @param  list<array{rule_identifier: string, category: string, severity: string, match_count: int}>  $findings
     */
    private function markScanFailed(array $findings, ?SecurityAlertSeverity $severity): void
    {
        try {
            DB::transaction(function () use ($findings, $severity): void {
                $audit = ItemContentAudit::query()->find($this->auditId);
                if ($audit === null) {
                    return;
                }

                $version = ItemContentVersion::query()
                    ->lockForUpdate()
                    ->find($audit->content_version_id);
                if ($version === null || in_array($version->scan_status, [
                    ItemContentScanStatus::CLEAN,
                    ItemContentScanStatus::FLAGGED,
                ], true)) {
                    return;
                }

                $version->forceFill([
                    'scan_status' => ItemContentScanStatus::FAILED,
                    'findings' => $findings,
                    'severity' => $severity,
                ])->save();
            });
        } catch (Throwable $exception) {
            Log::error('Could not persist failed item content scan status.', [
                'audit_id' => $this->auditId,
                'exception_class' => $exception::class,
            ]);
        }
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Item content moderation scan exhausted its retries.', [
            'audit_id' => $this->auditId,
            'exception_class' => $exception === null ? null : $exception::class,
        ]);
    }
}
