<?php

namespace App\Domains\Instagram\Jobs;

use App\Core\Data\JobQueue;
use App\Domains\Instagram\InstagramMediaFeed;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class RefreshInstagramMediaFeedJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;
    public array $backoff = [60, 300];
    public int $timeout = 30;

    public function __construct()
    {
        $this->onQueue(JobQueue::DEFAULT->value);
    }

    public function handle(InstagramMediaFeed $instagramMediaFeed): void
    {
        $instagramMediaFeed->refreshImages();
    }
}
