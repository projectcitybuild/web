<?php

namespace App\Domains\SecurityAlerts\Data;

use App\Core\Domains\MinecraftUUID\Data\MinecraftUUID;
use Carbon\CarbonImmutable;

final class SecurityAlertData
{
    /**
     * @param  array<string, mixed>  $evidence
     */
    public function __construct(
        public string $eventId,
        public string $type,
        public string $detector,
        public SecurityAlertSeverity $severity,
        public CarbonImmutable $occurredAt,
        public ?string $playerUuid,
        public ?string $playerName,
        public string $title,
        public string $description,
        public string $deduplicationKey,
        public array $evidence,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromPayload(string $eventId, array $payload): self
    {
        $player = $payload['player'] ?? null;

        return new self(
            eventId: $eventId,
            type: $payload['type'],
            detector: $payload['detector'],
            severity: SecurityAlertSeverity::from($payload['severity']),
            occurredAt: self::parseOccurredAt($payload['occurred_at']),
            playerUuid: is_array($player) ? (new MinecraftUUID($player['uuid']))->trimmed() : null,
            playerName: is_array($player) ? ($player['name'] ?? null) : null,
            title: $payload['title'],
            description: $payload['description'],
            deduplicationKey: $payload['deduplication_key'],
            evidence: $payload['evidence'],
        );
    }

    private static function parseOccurredAt(string $timestamp): CarbonImmutable
    {
        $microsecondPrecision = preg_replace(
            '/\.(\d{6})\d{1,3}(Z|\+00:00)$/',
            '.$1$2',
            $timestamp,
        ) ?? $timestamp;

        return CarbonImmutable::parse($microsecondPrecision)->utc();
    }
}
