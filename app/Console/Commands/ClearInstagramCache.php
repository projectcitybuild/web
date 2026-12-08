<?php

namespace App\Console\Commands;

use App\Domains\Instagram\InstagramMediaFeed;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('instagram:cache:clear')]
#[Description('Clear cached Instagram media and images')]
final class ClearInstagramCache extends Command
{
    public function handle(InstagramMediaFeed $mediaFeed): int
    {
        $mediaFeed->clearCache();

        $this->info('Instagram media feed cache and images cleared. Cached access token was preserved.');

        return self::SUCCESS;
    }
}
