<?php

namespace App\Console\Commands;

use App\Domains\ItemContentModeration\Services\ItemContentAuditMetricsReporter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('item-content-audits:metrics')]
#[Description('Report item content audit storage and deduplication metrics')]
final class ReportItemContentAuditMetrics extends Command
{
    public function handle(ItemContentAuditMetricsReporter $metricsReporter): int
    {
        $rows = [];
        foreach ($metricsReporter->metrics() as $label => $value) {
            $rows[] = [$label, $value];
        }

        $this->table(['Metric', 'Value'], $rows);

        return self::SUCCESS;
    }
}
