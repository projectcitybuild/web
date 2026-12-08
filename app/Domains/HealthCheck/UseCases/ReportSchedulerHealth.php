<?php

namespace App\Domains\HealthCheck\UseCases;

use App\Domains\HealthCheck\Data\SchedulerHealthCheck;
use App\Domains\HealthCheck\HealthCheckReporter;

final class ReportSchedulerHealth
{
    public function execute(): void
    {
        (new HealthCheckReporter(
            healthCheck: new SchedulerHealthCheck,
        ))->success();
    }
}
