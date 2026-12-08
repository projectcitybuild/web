<?php

namespace App\Domains\ItemContentModeration\Services;

use App\Domains\ItemContentModeration\Contracts\ItemContentModerationProvider;

final class ItemContentModerationService
{
    public function __construct(
        private readonly BlaspItemContentModerationProvider $blasp,
        private readonly OpenAiItemContentModerationProvider $openAi,
    ) {}

    /**
     * @param  string|array<string, string>  $content
     * @return array{
     *     results: list<array{
     *         provider: string,
     *         model: string,
     *         field_path: string,
     *         category_results: array<string, mixed>,
     *         scanned_at: string,
     *         findings: list<array<string, mixed>>
     *     }>,
     *     findings: list<array<string, mixed>>
     * }
     */
    public function scan(string|array $content): array
    {
        $textFields = is_string($content)
            ? ['item.content' => $content]
            : $content;

        /** @var list<ItemContentModerationProvider> $providers */
        $providers = [$this->blasp];

        if (config('item_content_moderation.openai.enabled')) {
            $providers[] = $this->openAi;
        }

        $results = [];
        $findings = [];
        foreach ($providers as $provider) {
            $providerResults = $provider->scan($textFields);

            foreach ($providerResults as $providerResult) {
                $results[] = $providerResult->toArray();

                foreach ($providerResult->findings as $finding) {
                    $finding['field_path'] = $providerResult->fieldPath;
                    $findings[] = $finding;
                }
            }
        }

        return [
            'results' => $results,
            'findings' => $findings,
        ];
    }
}
