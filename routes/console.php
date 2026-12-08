<?php

use App\Domains\Bans\Data\UnbanType;
use App\Domains\BuilderRankApplications\Services\BuilderRankReminderService;
use App\Domains\Donations\UseCases\ExpireDonorPerks;
use App\Domains\HealthCheck\Data\SchedulerHealthCheck;
use App\Domains\HealthCheck\HealthCheckReporter;
use App\Domains\Instagram\InstagramMediaFeed;
use App\Domains\Instagram\Jobs\RefreshInstagramAccessTokenJob;
use App\Domains\Instagram\Jobs\RefreshInstagramMediaFeedJob;
use App\Domains\ItemContentModeration\Data\ItemContentScanStatus;
use App\Domains\ItemContentModeration\Jobs\PruneExpiredItemContentData;
use App\Domains\MinecraftStats\Jobs\IncrementPlayerStatsBatchJob;
use App\Domains\Permissions\WebManagePermission;
use App\Domains\SecurityAlerts\Jobs\ProcessSecurityAlertJob;
use App\Domains\SecurityAlerts\Services\SecurityAlertService;
use App\Models\GamePlayerBan;
use App\Models\Permission;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;
use Spatie\Sitemap\SitemapGenerator;

Artisan::command('sitemap:generate', function () {
    try {
        SitemapGenerator::create(config('app.url'))
            ->setMaximumCrawlCount(50_000)
            ->shouldCrawl(function (string $url): bool {
                $query = parse_url($url, PHP_URL_QUERY);

                return ! is_string($query) || ! str_contains($query, 'page=');
            })
            ->writeToFile(public_path('sitemap.xml'));

        Log::info('Generated sitemap.xml');
    } catch (Exception $e) {
        Log::error('Failed to generate sitemap.xml', ['exception' => $e]);
    }
});

Artisan::command('donor-perks:expire', function () {
    app()->make(ExpireDonorPerks::class)->execute();
});

Artisan::command('bans:expire', function () {
    GamePlayerBan::whereNull('unbanned_at')
        ->whereDate('expires_at', '<=', now())
        ->update([
            'unbanned_at' => now(),
            'unban_type' => UnbanType::EXPIRED->value,
        ]);
});

Artisan::command('healthcheck:scheduler', function () {
    $reporter = new HealthCheckReporter(
        healthCheck: new SchedulerHealthCheck,
    );
    $reporter->success();
});

Artisan::command('build-rank-apps:remind', function () {
    (new BuilderRankReminderService)->remind();
});

Artisan::command('permissions:seed', function () {
    foreach (WebManagePermission::cases() as $permission) {
        $exists = Permission::where('name', $permission->value)->exists();
        if ($exists) {
            $this->info('Skipping '.$permission->value.': already exists.');
        } else {
            Permission::create(['name' => $permission->value]);
            $this->info('Created '.$permission->value);
        }
    }
});

Artisan::command('instagram:cache:clear', function () {
    app(InstagramMediaFeed::class)->clearCache();

    $this->info('Instagram media feed cache and images cleared. Cached access token was preserved.');
})->purpose('Clear cached Instagram media and images');

Artisan::command('instagram:feed:refresh', function () {
    dispatch(new RefreshInstagramMediaFeedJob);

    $this->info('Instagram media feed refresh job queued.');
})->purpose('Queue an Instagram media feed refresh');

Artisan::command('instagram:token:refresh', function () {
    dispatch(new RefreshInstagramAccessTokenJob);

    $this->info('Instagram access token refresh job queued.');
})->purpose('Queue an Instagram access token refresh');

Artisan::command('item-content-audits:prune', function () {
    dispatch(new PruneExpiredItemContentData);

    $this->info('Item content audit cleanup job queued.');
})->purpose('Queue cleanup for expired item content audit data');

Artisan::command('item-content-audits:metrics', function () {
    $totalEvents = (int) DB::table('item_content_versions')->sum('occurrence_count');
    $uniqueVersions = DB::table('item_content_versions')->count();

    $deduplicationRatio = $totalEvents === 0
        ? 0
        : ($totalEvents - $uniqueVersions) / $totalEvents;

    $groupedOccurrences = DB::table('security_alerts')
        ->where('detector', 'item_content.local_rules')
        ->pluck('occurrence_count')
        ->sum(fn ($count): int => max(0, (int) $count - 1));

    $this->table(['Metric', 'Value'], [
        ['Total audit events received', $totalEvents],
        ['Unique content versions', $uniqueVersions],
        ['Deduplication ratio', number_format($deduplicationRatio * 100, 2).'%'],
        [
            'Clean content versions',
            DB::table('item_content_versions')->where('scan_status', ItemContentScanStatus::CLEAN->value)->count(),
        ],
        [
            'Flagged content versions',
            DB::table('item_content_versions')->where('scan_status', ItemContentScanStatus::FLAGGED->value)->count(),
        ],
        [
            'Expired content bodies',
            DB::table('item_content_versions')
                ->whereNull('content')
                ->whereNotNull('body_expired_at')
                ->count(),
        ],
        [
            'Approximate content body bytes',
            (int) DB::table('item_content_versions')
                ->whereNotNull('content')
                ->sum(DB::raw('LENGTH(content)')),
        ],
        ['Alerts grouped by deduplication', $groupedOccurrences],
    ]);
})->purpose('Report item content audit storage and deduplication metrics');

Schedule::job(new PruneExpiredItemContentData)->daily()->withoutOverlapping();

Artisan::command('server-events:recover-stats', function () {
    DB::table('server_event_receipts')
        ->where('event_type', 'minecraft.player_stats')
        ->whereNull('response_body')
        ->whereNotNull('processing_payload')
        ->where('updated_at', '<=', now()->subMinutes(5))
        ->orderBy('created_at')
        ->limit(100)
        ->get()
        ->each(function (object $receipt) {
            $claimed = DB::table('server_event_receipts')
                ->where('server_id', $receipt->server_id)
                ->where('event_type', $receipt->event_type)
                ->where('event_id', $receipt->event_id)
                ->whereNull('response_body')
                ->where('updated_at', $receipt->updated_at)
                ->update(['updated_at' => now()]);

            if ($claimed !== 1) {
                return;
            }

            $payload = json_decode($receipt->processing_payload, true, flags: JSON_THROW_ON_ERROR);
            Bus::dispatch(IncrementPlayerStatsBatchJob::fromReservedPayload(
                serverId: (int) $receipt->server_id,
                eventId: $receipt->event_id,
                payload: $payload,
            ));
        });
})->purpose('Recover reserved stats events that were not processed');

Schedule::command('server-events:recover-stats')->everyMinute()->withoutOverlapping();

Artisan::command('server-events:recover-security-alerts', function () {
    DB::table('server_event_receipts')
        ->where('event_type', SecurityAlertService::EVENT_TYPE)
        ->whereNull('response_body')
        ->whereNotNull('processing_payload')
        ->where('updated_at', '<=', now()->subMinutes(5))
        ->orderBy('created_at')
        ->limit(100)
        ->get()
        ->each(function (object $receipt): void {
            $claimed = DB::table('server_event_receipts')
                ->where('server_id', $receipt->server_id)
                ->where('event_type', $receipt->event_type)
                ->where('event_id', $receipt->event_id)
                ->whereNull('response_body')
                ->where('updated_at', $receipt->updated_at)
                ->update(['updated_at' => now()]);

            if ($claimed !== 1) {
                return;
            }

            $payload = json_decode($receipt->processing_payload, true, flags: JSON_THROW_ON_ERROR);
            Bus::dispatch(ProcessSecurityAlertJob::fromReservedPayload(
                serverId: (int) $receipt->server_id,
                eventId: $receipt->event_id,
                payload: $payload,
            ));
        });
})->purpose('Recover reserved security alerts that were not processed');

Schedule::command('server-events:recover-security-alerts')->everyMinute()->withoutOverlapping();
