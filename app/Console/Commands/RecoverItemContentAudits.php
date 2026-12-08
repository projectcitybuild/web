<?php

namespace App\Console\Commands;

use App\Domains\ItemContentModeration\Services\ItemContentModerationOutboxDispatcher;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('item-content-audits:recover {--failed}')]
#[Description('Recover stuck item content moderation scans')]
final class RecoverItemContentAudits extends Command
{
    public function handle(ItemContentModerationOutboxDispatcher $dispatcher): int
    {
        $recovered = $dispatcher->recoverStuck();
        $requeuedPending = $dispatcher->requeuePending();
        $requeuedFailed = $this->option('failed') ? $dispatcher->requeueFailed() : 0;
        $dispatched = $dispatcher->dispatchDue();

        $this->table(['Recovered stuck', 'Pending requeued', 'Failed requeued', 'Dispatched'], [
            [$recovered, $requeuedPending, $requeuedFailed, $dispatched],
        ]);

        return self::SUCCESS;
    }
}
