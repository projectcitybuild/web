<?php

namespace App\Console\Commands;

use Exception;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Spatie\Sitemap\SitemapGenerator;

#[Signature('sitemap:generate')]
final class GenerateSitemap extends Command
{
    public function handle(): int
    {
        try {
            SitemapGenerator::create(config('app.url'))
                ->setMaximumCrawlCount(50_000)
                ->shouldCrawl(function (string $url): bool {
                    $query = parse_url($url, PHP_URL_QUERY);

                    return ! is_string($query) || ! str_contains($query, 'page=');
                })
                ->writeToFile(public_path('sitemap.xml'));

            Log::info('Generated sitemap.xml');
        } catch (Exception $exception) {
            Log::error('Failed to generate sitemap.xml', ['exception' => $exception]);
        }

        return self::SUCCESS;
    }
}
