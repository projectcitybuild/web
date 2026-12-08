<?php

namespace App\Console\Commands;

use App\Domains\SecurityAlerts\UseCases\RecoverReservedSecurityAlerts;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('server-events:recover-security-alerts')]
#[Description('Recover reserved security alerts that were not processed')]
final class RecoverServerEventSecurityAlerts extends Command
{
    public function handle(RecoverReservedSecurityAlerts $recoverReservedSecurityAlerts): int
    {
        $recoverReservedSecurityAlerts->execute();

        return self::SUCCESS;
    }
}
