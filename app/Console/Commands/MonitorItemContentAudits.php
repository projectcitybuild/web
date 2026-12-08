<?php

namespace App\Console\Commands;

use App\Domains\SecurityAlerts\Data\SecurityAlertData;
use App\Domains\SecurityAlerts\Data\SecurityAlertSeverity;
use App\Domains\SecurityAlerts\Services\SecurityAlertService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

#[Signature('item-content-audits:monitor')]
#[Description('Report item content moderation backlog and provider failures')]
final class MonitorItemContentAudits extends Command
{
    public function handle(SecurityAlertService $securityAlertService): int
    {
        $pendingThreshold = max(
            1,
            (int) config('item_content_moderation.outbox.pending_alert_minutes', 10),
        );
        $queueStartTimeout = max(
            1,
            (int) config('item_content_moderation.outbox.queue_start_timeout_minutes', 5),
        );
        $repeatedFailureThreshold = max(
            1,
            (int) config('item_content_moderation.outbox.repeated_failure_attempts', 3),
        );
        $pendingOld = DB::table('item_content_moderation_outbox')
            ->where('status', 'pending')
            ->where('created_at', '<=', now()->subMinutes($pendingThreshold))
            ->count();
        $dispatchedNotStarted = DB::table('item_content_moderation_outbox')
            ->where('status', 'processing')
            ->whereNull('processing_started_at')
            ->whereNotNull('dispatched_at')
            ->where('dispatched_at', '<=', now()->subMinutes($queueStartTimeout))
            ->count();
        $repeatedFailures = DB::table('item_content_moderation_outbox')
            ->whereIn('status', ['pending', 'processing', 'failed'])
            ->where('attempt_count', '>=', $repeatedFailureThreshold)
            ->count();
        $failed = DB::table('item_content_moderation_outbox')->where('status', 'failed')->count();
        $openAiRateLimits = DB::table('item_content_moderation_outbox')
            ->where('last_error', 'like', '%OpenAI HTTP 429%')
            ->count();
        $openAiTimeouts = DB::table('item_content_moderation_outbox')
            ->where('last_error', 'like', '%OpenAI timeout%')
            ->count();

        $metrics = [
            'Pending scans older than threshold' => $pendingOld,
            'Dispatched scans not started before timeout' => $dispatchedNotStarted,
            'Repeated moderation failures' => $repeatedFailures,
            'Outbox entries over retry limit' => $failed,
            'OpenAI rate-limit errors' => $openAiRateLimits,
            'OpenAI timeout errors' => $openAiTimeouts,
        ];
        $this->table(['Metric', 'Count'], collect($metrics)
            ->map(fn (int $count, string $label): array => [$label, $count])
            ->values()
            ->all());

        if (array_sum($metrics) > 0) {
            Log::warning('Item content moderation monitoring found outstanding work or failures.', $metrics);

            $securityAlertService->createOrGroup(new SecurityAlertData(
                eventId: (string) Str::uuid(),
                type: 'system.item_content_moderation',
                detector: 'item_content.monitor',
                severity: SecurityAlertSeverity::HIGH,
                occurredAt: now()->toImmutable(),
                playerUuid: null,
                playerName: null,
                title: 'Item content moderation requires attention',
                description: 'The moderation monitor found outstanding issues: '.collect($metrics)
                    ->filter(fn (int $count): bool => $count > 0)
                    ->map(fn (int $count, string $label): string => "{$label}: {$count}")
                    ->implode('; '),
                deduplicationKey: 'item-content-moderation:monitor',
                evidence: ['metrics' => $metrics],
            ));
        }

        return self::SUCCESS;
    }
}
