<?php

namespace App\Console\Commands;

use App\Domains\BuilderRankApplications\Services\BuilderRankReminderService;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('build-rank-apps:remind')]
final class RemindBuilderRankApplications extends Command
{
    public function handle(BuilderRankReminderService $reminderService): int
    {
        $reminderService->remind();

        return self::SUCCESS;
    }
}
