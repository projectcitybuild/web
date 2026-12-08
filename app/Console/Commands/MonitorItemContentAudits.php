<?php

namespace App\Console\Commands;

use App\Domains\ItemContentModeration\Services\ItemContentModerationMonitor as ItemContentMonitor;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('item-content-audits:monitor')]
#[Description('Report item content moderation backlog and provider failures')]
final class MonitorItemContentAudits extends Command
{
    public function handle(ItemContentMonitor $monitor): int
    {
        $metrics = $monitor->monitor();
        $this->table(['Metric', 'Count'], collect($metrics)
            ->map(fn (int $count, string $label): array => [$label, $count])
            ->values()
            ->all());

        return self::SUCCESS;
    }
}
