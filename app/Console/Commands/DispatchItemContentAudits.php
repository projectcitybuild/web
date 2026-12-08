<?php

namespace App\Console\Commands;

use App\Domains\ItemContentModeration\Services\ItemContentModerationOutboxDispatcher;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('item-content-audits:dispatch')]
#[Description('Dispatch pending item content moderation scans')]
final class DispatchItemContentAudits extends Command
{
    public function handle(ItemContentModerationOutboxDispatcher $dispatcher): int
    {
        $count = $dispatcher->dispatchDue();

        $this->info("Dispatched {$count} item content moderation scan(s).");

        return self::SUCCESS;
    }
}
