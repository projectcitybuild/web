<?php

namespace App\Console\Commands;

use App\Domains\HealthCheck\UseCases\ReportSchedulerHealth as ReportSchedulerHealthUseCase;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('healthcheck:scheduler')]
final class ReportSchedulerHealth extends Command
{
    public function handle(ReportSchedulerHealthUseCase $reportSchedulerHealth): int
    {
        $reportSchedulerHealth->execute();

        return self::SUCCESS;
    }
}
