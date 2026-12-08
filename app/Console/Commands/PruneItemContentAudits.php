<?php

namespace App\Console\Commands;

use App\Domains\ItemContentModeration\Jobs\PruneExpiredItemContentData;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('item-content-audits:prune')]
#[Description('Queue cleanup for expired item content audit data')]
final class PruneItemContentAudits extends Command
{
    public function handle(): int
    {
        dispatch(new PruneExpiredItemContentData);

        $this->info('Item content audit cleanup job queued.');

        return self::SUCCESS;
    }
}
