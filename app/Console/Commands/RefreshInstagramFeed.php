<?php

namespace App\Console\Commands;

use App\Domains\Instagram\Jobs\RefreshInstagramMediaFeedJob;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('instagram:feed:refresh')]
#[Description('Queue an Instagram media feed refresh')]
final class RefreshInstagramFeed extends Command
{
    public function handle(): int
    {
        dispatch(new RefreshInstagramMediaFeedJob);

        $this->info('Instagram media feed refresh job queued.');

        return self::SUCCESS;
    }
}
