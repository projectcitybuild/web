<?php

namespace App\Console\Commands;

use App\Domains\Bans\UseCases\ExpireExpiredPlayerBans;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('bans:expire')]
final class ExpireBans extends Command
{
    public function handle(ExpireExpiredPlayerBans $expireExpiredPlayerBans): int
    {
        $expireExpiredPlayerBans->execute();

        return self::SUCCESS;
    }
}
