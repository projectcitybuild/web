<?php

namespace App\Console\Commands;

use App\Domains\Instagram\Jobs\RefreshInstagramAccessTokenJob;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('instagram:token:refresh')]
#[Description('Queue an Instagram access token refresh')]
final class RefreshInstagramToken extends Command
{
    public function handle(): int
    {
        dispatch(new RefreshInstagramAccessTokenJob);

        $this->info('Instagram access token refresh job queued.');

        return self::SUCCESS;
    }
}
