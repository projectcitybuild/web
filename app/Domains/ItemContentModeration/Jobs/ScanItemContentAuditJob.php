<?php

namespace App\Domains\ItemContentModeration\Jobs;

use App\Core\Data\JobQueue;
use App\Domains\ItemContentModeration\Data\ItemContentScanStatus;
use App\Domains\ItemContentModeration\Services\ItemContentModerationOutboxDispatcher;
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

    public int $tries = 1;
    public int $timeout = 30;

    public function __construct(
        public string $auditId,
        public ?string $attemptToken = null,
    ) {
        $this->onQueue(JobQueue::DEFAULT->value);
    }

    public function handle(
        ItemContentModerationService $moderation,
        SecurityAlertService $securityAlerts,
        ?ItemContentModerationOutboxDispatcher $outbox = null,
    ): void {
        $outbox ??= app(ItemContentModerationOutboxDispatcher::class);
        $attemptToken = $this->attemptToken;
        if ($attemptToken === null) {
            Log::warning('Item content moderation job was skipped because it has no attempt token.', [
                'audit_id' => $this->auditId,
            ]);

            return;
        }

        try {
            $claimed = DB::table('item_content_moderation_outbox')
                ->where('audit_id', $this->auditId)
                ->whereIn('status', ['dispatching', 'dispatched'])
                ->where('attempt_token', $attemptToken)
                ->whereNull('processing_started_at')
                ->update([
                    'status' => 'processing',
                    'processing_started_at' => now(),
                    'updated_at' => now(),
                ]);

            if ($claimed !== 1) {
                if (! DB::table('item_content_moderation_outbox')
                    ->where('audit_id', $this->auditId)
                    ->exists()) {
                    throw new \LogicException('The item content moderation outbox entry is missing.');
                }

                return;
            }

            $audit = ItemContentAudit::query()->findOrFail($this->auditId);
            $version = ItemContentVersion::query()->findOrFail($audit->content_version_id);
            $scan = null;

            if (! in_array($version->scan_status, [
                ItemContentScanStatus::CLEAN,
                ItemContentScanStatus::FLAGGED,
            ], true)) {
                if ($version->content === null) {
                    throw new \LogicException('Pending item content is missing its original body.');
                }
                $textFields = $version->content_fields ?? $this->legacyTextFields(
                    $version->content_type->value,
                    $version->content,
                    $audit->metadata,
                );
                $scan = $moderation->scan($textFields);
            }

            DB::transaction(function () use ($scan, $securityAlerts, $attemptToken): void {
                $outboxEntry = DB::table('item_content_moderation_outbox')
                    ->where('audit_id', $this->auditId)
                    ->where('status', 'processing')
                    ->where('attempt_token', $attemptToken)
                    ->lockForUpdate()
                    ->first();

                if ($outboxEntry === null) {
                    return;
                }

                $audit = ItemContentAudit::query()
                    ->lockForUpdate()
                    ->findOrFail($this->auditId);
                $version = ItemContentVersion::query()
                    ->lockForUpdate()
                    ->findOrFail($audit->content_version_id);

                if (in_array($version->scan_status, [
                    ItemContentScanStatus::CLEAN,
                    ItemContentScanStatus::FLAGGED,
                ], true)) {
                    $findings = $version->findings ?? [];
                    $moderationResults = $version->moderation_results ?? [];
                } else {
                    if ($scan === null) {
                        throw new \LogicException('The item content scan result is missing.');
                    }
                    $findings = $scan['findings'];
                    $moderationResults = $scan['results'];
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
                        'moderation_results' => $moderationResults,
                        'severity' => $severity,
                        'content_expires_at' => $version->last_seen_at->addDays(max(0, (int) config(
                            "item_content_moderation.retention.{$retentionKey}",
                            $scanStatus === ItemContentScanStatus::FLAGGED ? 180 : 14,
                        ))),
                    ])->save();
                }

                $severity = $version->severity;
                $moderationStatus = $version->scan_status === ItemContentScanStatus::FLAGGED
                    ? ItemContentScanStatus::FLAGGED
                    : ItemContentScanStatus::CLEAN;

                if (
                    $version->scan_status === ItemContentScanStatus::FLAGGED
                    && $severity !== null
                    && $audit->security_alert_id === null
                ) {
                    $alert = $securityAlerts->createOrGroup(
                        new SecurityAlertData(
                            eventId: $audit->event_id,
                            type: 'minecraft.content_moderation',
                            detector: $this->detector($findings),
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
                }

                $audit->forceFill(['moderation_status' => $moderationStatus])->save();
                DB::table('item_content_moderation_outbox')
                    ->where('audit_id', $this->auditId)
                    ->where('status', 'processing')
                    ->where('attempt_token', $attemptToken)
                    ->update([
                        'status' => 'completed',
                        'attempt_token' => null,
                        'processing_started_at' => null,
                        'last_error' => null,
                        'updated_at' => now(),
                    ]);
            });
        } catch (Throwable $exception) {
            $outbox->recordScanFailure($this->auditId, $attemptToken, $exception);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $findings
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
     * @param  list<array<string, mixed>>  $findings
     */
    private function detector(array $findings): string
    {
        return collect($findings)->contains(fn (array $finding): bool => $finding['provider'] === 'openai')
            ? 'item_content.moderation'
            : 'item_content.blasp';
    }

    /**
     * @param  list<array<string, mixed>>  $findings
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
     * @param  array<string, mixed>  $metadata
     * @return array<string, string>
     */
    private function legacyTextFields(string $contentType, string $content, array $metadata): array
    {
        return match ($contentType) {
            'sign' => collect(explode("\n", $content))
                ->mapWithKeys(fn (string $line, int $index): array => ["sign.lines[{$index}]" => $line])
                ->all(),
            'book' => [
                ...collect(explode("\n", $content))
                    ->mapWithKeys(fn (string $page, int $index): array => ["book.pages[{$index}]" => $page])
                    ->all(),
                ...array_filter([
                    'book.title' => $metadata['title'] ?? null,
                    'book.author' => $metadata['author'] ?? null,
                ], fn (mixed $value): bool => is_string($value)),
            ],
            default => ['item.custom_name' => $content],
        };
    }
}
