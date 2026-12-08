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
        $result = $dispatcher->recoverAndDispatch((bool) $this->option('failed'));

        $this->table(['Recovered stuck', 'Pending requeued', 'Failed requeued', 'Dispatched'], [
            [
                $result['recovered'],
                $result['pending_requeued'],
                $result['failed_requeued'],
                $result['dispatched'],
            ],
        ]);

        return self::SUCCESS;
    }
}
