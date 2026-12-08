<?php

namespace App\Console\Commands;

use App\Domains\MinecraftStats\UseCases\RecoverReservedPlayerStatsEvents;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('server-events:recover-stats')]
#[Description('Recover reserved stats events that were not processed')]
final class RecoverServerEventStats extends Command
{
    public function handle(RecoverReservedPlayerStatsEvents $recoverReservedPlayerStatsEvents): int
    {
        $recoverReservedPlayerStatsEvents->execute();

        return self::SUCCESS;
    }
}
