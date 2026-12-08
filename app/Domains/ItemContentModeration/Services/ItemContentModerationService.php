<?php

namespace App\Domains\ItemContentModeration\Services;

use App\Domains\SecurityAlerts\Data\SecurityAlertSeverity;
use Blaspsoft\Blasp\Enums\Severity as BlaspSeverity;
use Blaspsoft\Blasp\Facades\Blasp;
use LogicException;

class ItemContentModerationService
{
    /**
     * @return list<array{rule_identifier: string, category: string, severity: string, match_count: int}>
     */
    public function scan(string $content): array
    {
        $result = Blasp::english()->check($content);
        if (! $result->isOffensive()) {
            return [];
        }

        $detectedSeverity = $result->severity();
        if ($detectedSeverity === null) {
            throw new LogicException('Blasp returned an offensive result without a severity.');
        }

        $severity = match ($detectedSeverity) {
            BlaspSeverity::Mild => SecurityAlertSeverity::LOW,
            BlaspSeverity::Moderate => SecurityAlertSeverity::MEDIUM,
            BlaspSeverity::High => SecurityAlertSeverity::HIGH,
            BlaspSeverity::Extreme => SecurityAlertSeverity::CRITICAL,
        };

        return [[
            'rule_identifier' => 'blasp.profanity',
            'category' => 'profanity',
            'severity' => $severity->value,
            'match_count' => $result->count(),
        ]];
    }
}
