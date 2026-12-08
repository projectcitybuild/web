<?php

namespace App\Console\Commands;

use App\Domains\Bans\Data\UnbanType;
use App\Models\GamePlayerBan;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('bans:expire')]
final class ExpireBans extends Command
{
    public function handle(): int
    {
        GamePlayerBan::whereNull('unbanned_at')
            ->whereDate('expires_at', '<=', now())
            ->update([
                'unbanned_at' => now(),
                'unban_type' => UnbanType::EXPIRED->value,
            ]);

        return self::SUCCESS;
    }
}
