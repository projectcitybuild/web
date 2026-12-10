<?php

namespace App\Domains\ItemContentModeration\Services;

use App\Domains\ItemContentModeration\Contracts\ItemContentModerationProvider;
use App\Domains\ItemContentModeration\Data\ItemContentModerationResultData;
use App\Domains\SecurityAlerts\Data\SecurityAlertSeverity;
use Blaspsoft\Blasp\Enums\Severity as BlaspSeverity;
use Blaspsoft\Blasp\Facades\Blasp;
use LogicException;

final class BlaspItemContentModerationProvider implements ItemContentModerationProvider
{
    /**
     * @param  array<string, string>  $textFields
     * @return list<ItemContentModerationResultData>
     */
    public function scan(array $textFields): array
    {
        $results = [];

        foreach ($textFields as $fieldPath => $text) {

            // Blasp treats "3" as "e", so this harmless label matches "teste".
            $result = Blasp::english()
                ->configure(falsePositives: ['test 3'])
                ->check($text);

            $scannedAt = now()->toIso8601String();
            $findings = [];
            $categoryResults = [
                'profanity' => [
                    'flagged' => false,
                    'match_count' => $result->count(),
                ],
            ];

            if ($result->isOffensive()) {
                $detectedSeverity = $result->severity();
                if ($detectedSeverity === null) {
                    throw new LogicException('Blasp returned an offensive result without a severity.');
                }

                $severity = match ($detectedSeverity) {
                    BlaspSeverity::Mild => null, // Not worth alerting
                    BlaspSeverity::Moderate => SecurityAlertSeverity::LOW,
                    BlaspSeverity::High => SecurityAlertSeverity::MEDIUM,
                    BlaspSeverity::Extreme => SecurityAlertSeverity::HIGH,
                };
                $categoryResults['profanity']['flagged'] = true;
                if ($severity !== null) {
                    $findings[] = [
                        'rule_identifier' => 'blasp.profanity',
                        'category' => 'profanity',
                        'severity' => $severity->value,
                        'match_count' => $result->count(),
                        'provider' => 'blasp',
                        'model' => 'blasp-english',
                        'category_results' => $categoryResults,
                        'scanned_at' => $scannedAt,
                    ];
                }
            }

            $results[] = new ItemContentModerationResultData(
                provider: 'blasp',
                model: 'blasp-english',
                fieldPath: $fieldPath,
                categoryResults: $categoryResults,
                scannedAt: $scannedAt,
                findings: $findings,
            );
        }

        return $results;
    }
}
