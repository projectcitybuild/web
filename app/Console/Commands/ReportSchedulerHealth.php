<?php

namespace App\Console\Commands;

use App\Domains\HealthCheck\Data\SchedulerHealthCheck;
use App\Domains\HealthCheck\HealthCheckReporter;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('healthcheck:scheduler')]
final class ReportSchedulerHealth extends Command
{
    public function handle(): int
    {
        $reporter = new HealthCheckReporter(
            healthCheck: new SchedulerHealthCheck,
        );
        $reporter->success();

        return self::SUCCESS;
    }
}
