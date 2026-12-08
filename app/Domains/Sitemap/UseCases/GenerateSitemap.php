<?php

namespace App\Domains\Sitemap\UseCases;

use Exception;
use Illuminate\Support\Facades\Log;
use Spatie\Sitemap\SitemapGenerator;

final class GenerateSitemap
{
    public function execute(): void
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
    }
}
