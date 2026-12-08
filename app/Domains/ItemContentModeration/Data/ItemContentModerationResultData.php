<?php

namespace App\Domains\ItemContentModeration\Data;

final readonly class ItemContentModerationResultData
{
    /**
     * @param  array<string, mixed>  $categoryResults
     * @param  list<array<string, mixed>>  $findings
     */
    public function __construct(
        public string $provider,
        public string $model,
        public string $fieldPath,
        public array $categoryResults,
        public string $scannedAt,
        public array $findings,
    ) {}

    /**
     * @return array{
     *     provider: string,
     *     model: string,
     *     field_path: string,
     *     category_results: array<string, mixed>,
     *     scanned_at: string,
     *     findings: list<array<string, mixed>>
     * }
     */
    public function toArray(): array
    {
        return [
            'provider' => $this->provider,
            'model' => $this->model,
            'field_path' => $this->fieldPath,
            'category_results' => $this->categoryResults,
            'scanned_at' => $this->scannedAt,
            'findings' => $this->findings,
        ];
    }
}
