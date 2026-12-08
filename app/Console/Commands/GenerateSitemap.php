<?php

namespace App\Console\Commands;

use App\Domains\Sitemap\UseCases\GenerateSitemap as GenerateSitemapUseCase;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('sitemap:generate')]
final class GenerateSitemap extends Command
{
    public function handle(GenerateSitemapUseCase $generateSitemap): int
    {
        $generateSitemap->execute();

        return self::SUCCESS;
    }
}
