<?php

namespace App\Domains\ItemContentModeration\Services;

use App\Domains\ItemContentModeration\Contracts\ItemContentModerationProvider;
use App\Domains\ItemContentModeration\Data\ItemContentModerationResultData;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use LogicException;
use UnexpectedValueException;

final class OpenAiItemContentModerationProvider implements ItemContentModerationProvider
{
    /**
     * @param  array<string, string>  $textFields
     * @return list<ItemContentModerationResultData>
     */
    public function scan(array $textFields): array
    {
        $apiKey = config('item_content_moderation.openai.api_key');
        if (! is_string($apiKey) || trim($apiKey) === '') {
            throw new LogicException('OpenAI moderation is enabled but its API key is not configured.');
        }

        $paths = [];
        $texts = [];
        foreach ($textFields as $fieldPath => $text) {
            if (trim($text) === '') {
                continue;
            }
            $paths[] = $fieldPath;
            $texts[] = $text;
        }

        if ($texts === []) {
            return [];
        }

        $model = (string) config('item_content_moderation.openai.model');
        try {
            $response = Http::acceptJson()
                ->withToken($apiKey)
                ->timeout(max(1, (int) config('item_content_moderation.openai.timeout_seconds', 10)))
                ->post('https://api.openai.com/v1/moderations', [
                    'model' => $model,
                    'input' => $texts,
                ]);
            $response->throw();
        } catch (RequestException $exception) {
            if ($exception->response->status() === 429) {
                throw new LogicException('OpenAI moderation rate limit reached.', previous: $exception);
            }

            throw $exception;
        } catch (ConnectionException $exception) {
            throw new LogicException('OpenAI moderation request timed out or could not connect.', previous: $exception);
        }

        $results = $response->json('results');
        if (! is_array($results) || count($results) !== count($texts)) {
            throw new UnexpectedValueException('OpenAI moderation returned an invalid result set.');
        }

        $configuredCategories = config('item_content_moderation.openai.categories', []);
        $moderationResults = [];
        foreach ($results as $index => $result) {
            if (! is_array($result)
                || ! is_array($result['categories'] ?? null)
                || ! is_array($result['category_scores'] ?? null)) {
                throw new UnexpectedValueException('OpenAI moderation returned an invalid category result.');
            }

            $categories = $result['categories'];
            $scores = $result['category_scores'];
            $categoryResults = [
                'flags' => $categories,
                'scores' => $scores,
            ];
            $scannedAt = now()->toIso8601String();
            $findings = [];

            foreach ($configuredCategories as $category => $severity) {
                if (($categories[$category] ?? false) !== true || ! is_string($severity)) {
                    continue;
                }

                $findings[] = [
                    'rule_identifier' => "openai.moderation.{$category}",
                    'category' => $category,
                    'severity' => $severity,
                    'match_count' => 1,
                    'score' => is_numeric($scores[$category] ?? null) ? (float) $scores[$category] : null,
                    'provider' => 'openai',
                    'model' => $model,
                    'category_results' => $categoryResults,
                    'scanned_at' => $scannedAt,
                ];
            }

            $moderationResults[] = new ItemContentModerationResultData(
                provider: 'openai',
                model: $model,
                fieldPath: $paths[$index],
                categoryResults: $categoryResults,
                scannedAt: $scannedAt,
                findings: $findings,
            );
        }

        return $moderationResults;
    }
}
