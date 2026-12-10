<?php

namespace App\Domains\ItemContentModeration\Jobs;

use App\Core\Data\JobQueue;
use App\Domains\ItemContentModeration\Data\ItemContentScanStatus;
use App\Domains\SecurityAlerts\Data\SecurityAlertSeverity;
use App\Domains\SecurityAlerts\Data\SecurityAlertStatus;
use App\Models\ItemContentVersion;
use App\Models\SecurityAlert;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class PruneExpiredItemContentData implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    private const BATCH_SIZE = 250;

    public function __construct()
    {
        $this->onQueue(JobQueue::MAINTENANCE->value);
    }

    public function handle(): void
    {
        $now = now();

        $this->expireContentBodies($now);
        $this->expireAuditMetadata($now);
    }

    private function expireContentBodies(Carbon $now): void
    {
        $cleanCutoff = $now->copy()->subDays(max(
            0,
            (int) config('item_content_moderation.retention.clean_content_days', 14),
        ));
        $flaggedCutoff = $now->copy()->subDays(max(
            0,
            (int) config('item_content_moderation.retention.flagged_content_days', 180),
        ));

        DB::transaction(function () use ($now, $cleanCutoff, $flaggedCutoff): void {
            $versions = ItemContentVersion::query()
                ->whereNotNull('content')
                ->where(function ($query) use ($cleanCutoff, $flaggedCutoff): void {
                    $query->where(function ($cleanQuery) use ($cleanCutoff): void {
                        $cleanQuery
                            ->where('scan_status', ItemContentScanStatus::CLEAN->value)
                            ->where('last_seen_at', '<=', $cleanCutoff);
                    })->orWhere(function ($flaggedQuery) use ($flaggedCutoff): void {
                        $flaggedQuery
                            ->where('scan_status', ItemContentScanStatus::FLAGGED->value)
                            ->where('last_seen_at', '<=', $flaggedCutoff);
                    });
                })
                ->orderBy('last_seen_at')
                ->limit(self::BATCH_SIZE)
                ->lockForUpdate()
                ->get();

            foreach ($versions as $version) {
                if ($this->hasUnresolvedHighSeverityAlert($version)) {
                    continue;
                }

                $version->forceFill([
                    'content' => null,
                    'content_fields' => null,
                    'body_expired_at' => $now,
                    'content_expires_at' => $version->last_seen_at->addDays(max(
                        0,
                        (int) config(
                            $version->scan_status === ItemContentScanStatus::FLAGGED
                                ? 'item_content_moderation.retention.flagged_content_days'
                                : 'item_content_moderation.retention.clean_content_days',
                            $version->scan_status === ItemContentScanStatus::FLAGGED ? 180 : 14,
                        ),
                    )),
                ])->save();
            }
        });
    }

    private function expireAuditMetadata(Carbon $now): void
    {
        $cleanCutoff = $now->copy()->subDays(max(
            0,
            (int) config('item_content_moderation.retention.clean_audit_event_days', 90),
        ));
        $flaggedCutoff = $now->copy()->subDays(max(
            0,
            (int) config('item_content_moderation.retention.flagged_audit_event_days', 180),
        ));

        DB::transaction(function () use ($cleanCutoff, $flaggedCutoff): void {
            $audits = DB::table('item_content_audits as audits')
                ->join('item_content_versions as versions', 'versions.id', '=', 'audits.content_version_id')
                ->where(function ($query) use ($cleanCutoff, $flaggedCutoff): void {
                    $query->where(function ($cleanQuery) use ($cleanCutoff): void {
                        $cleanQuery
                            ->where('versions.scan_status', ItemContentScanStatus::CLEAN->value)
                            ->where('audits.created_at', '<=', $cleanCutoff);
                    })->orWhere(function ($flaggedQuery) use ($flaggedCutoff): void {
                        $flaggedQuery
                            ->where('versions.scan_status', ItemContentScanStatus::FLAGGED->value)
                            ->where('audits.created_at', '<=', $flaggedCutoff);
                    });
                })
                ->select([
                    'audits.id',
                    'audits.content_version_id',
                    'versions.server_id',
                    'versions.severity',
                ])
                ->orderBy('audits.id')
                ->limit(self::BATCH_SIZE)
                ->lockForUpdate()
                ->get();

            if ($audits->isEmpty()) {
                return;
            }

            $versions = ItemContentVersion::query()
                ->whereIn('id', $audits->pluck('content_version_id')->unique())
                ->get()
                ->keyBy('id');
            $unresolvedByVersion = [];
            $eligibleIds = [];

            foreach ($audits as $audit) {
                $version = $versions->get($audit->content_version_id);
                if ($version === null) {
                    continue;
                }

                $unresolvedByVersion[$version->id] ??= $this->hasUnresolvedHighSeverityAlert($version);
                if (! $unresolvedByVersion[$version->id]) {
                    $eligibleIds[] = $audit->id;
                }
            }

            if ($eligibleIds !== []) {
                DB::table('item_content_audits')->whereIn('id', $eligibleIds)->delete();
            }
        });
    }

    private function hasUnresolvedHighSeverityAlert(ItemContentVersion $version): bool
    {
        if (! in_array($version->severity, [
            SecurityAlertSeverity::HIGH,
            SecurityAlertSeverity::CRITICAL,
        ], true)) {
            return false;
        }

        $alertIds = DB::table('item_content_audits')
            ->where('content_version_id', $version->id)
            ->whereNotNull('security_alert_id')
            ->select('security_alert_id');

        $linkedAlerts = SecurityAlert::query()->whereIn('id', $alertIds);
        if (! $linkedAlerts->exists()) {
            return true;
        }

        return SecurityAlert::query()
            ->whereIn('id', $alertIds)
            ->whereIn('status', [
                SecurityAlertStatus::OPEN->value,
                SecurityAlertStatus::INVESTIGATING->value,
            ])
            ->exists();
    }
}
