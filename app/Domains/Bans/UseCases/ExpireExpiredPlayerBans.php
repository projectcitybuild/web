<?php

namespace App\Domains\Bans\UseCases;

use App\Domains\Bans\Data\UnbanType;
use App\Models\GamePlayerBan;

final class ExpireExpiredPlayerBans
{
    public function execute(): void
    {
        GamePlayerBan::whereNull('unbanned_at')
            ->whereDate('expires_at', '<=', now())
            ->update([
                'unbanned_at' => now(),
                'unban_type' => UnbanType::EXPIRED->value,
            ]);
    }
}
