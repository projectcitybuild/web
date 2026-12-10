<?php

namespace App\Core\Data;

enum JobQueue: string
{
    // Time-sensitive operations that directly affect correctness or security.
    case CRITICAL = 'critical';

    // Short operations initiated by users or expected to complete quickly.
    case INTERACTIVE = 'interactive';

    // Normal asynchronous application work.
    case DEFAULT = 'default';

    // High-volume operations that can take time and should not interfere with interactive workloads.
    case BULK = 'bulk';

    // Periodic housekeeping and recovery operations.
    case MAINTENANCE = 'maintenance';

    public function label(): string
    {
        return match ($this) {
            self::CRITICAL => 'Critical',
            self::INTERACTIVE => 'Interactive',
            self::DEFAULT => 'Default',
            self::BULK => 'Bulk',
            self::MAINTENANCE => 'Maintenance',
        };
    }

    public static function normalize(string $queue): string
    {
        while (str_starts_with($queue, 'queues:') || str_starts_with($queue, 'queue:')) {
            $queue = substr($queue, str_starts_with($queue, 'queues:') ? 7 : 6);
        }

        return $queue;
    }

    public static function labelFor(?string $queue): string
    {
        if ($queue === null) {
            return self::DEFAULT->label();
        }

        $queue = self::normalize($queue);

        return self::tryFrom($queue)?->label() ?? $queue;
    }
}
