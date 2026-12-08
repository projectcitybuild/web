<?php

namespace App\Domains\ItemContentModeration\Services;

use App\Domains\ItemContentModeration\Data\ItemContentScanStatus;
use Illuminate\Support\Facades\DB;

final class ItemContentAuditMetricsReporter
{
    /**
     * @return array<string, int|string>
     */
    public function metrics(): array
    {
        $totalEvents = (int) DB::table('item_content_versions')->sum('occurrence_count');
        $uniqueVersions = DB::table('item_content_versions')->count();

        $deduplicationRatio = $totalEvents === 0
            ? 0
            : ($totalEvents - $uniqueVersions) / $totalEvents;

        $groupedOccurrences = DB::table('security_alerts')
            ->whereIn('detector', [
                'item_content.local_rules',
                'item_content.blasp',
                'item_content.moderation',
            ])
            ->pluck('occurrence_count')
            ->sum(fn ($count): int => max(0, (int) $count - 1));

        return [
            'Total audit events received' => $totalEvents,
            'Unique content versions' => $uniqueVersions,
            'Deduplication ratio' => number_format($deduplicationRatio * 100, 2).'%',
            'Clean content versions' => DB::table('item_content_versions')
                ->where('scan_status', ItemContentScanStatus::CLEAN->value)
                ->count(),
            'Flagged content versions' => DB::table('item_content_versions')
                ->where('scan_status', ItemContentScanStatus::FLAGGED->value)
                ->count(),
            'Expired content bodies' => DB::table('item_content_versions')
                ->whereNull('content')
                ->whereNotNull('body_expired_at')
                ->count(),
            'Approximate content body bytes' => (int) DB::table('item_content_versions')
                ->whereNotNull('content')
                ->sum(DB::raw('LENGTH(content)')),
            'Alerts grouped by deduplication' => $groupedOccurrences,
        ];
    }
}
