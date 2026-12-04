<?php

namespace Database\Factories;

use App\Models\SecurityAlert;
use App\Models\Server;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<SecurityAlert>
 */
class SecurityAlertFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $occurredAt = now();

        return [
            'id' => (string) Str::uuid(),
            'server_id' => Server::factory(),
            'event_id' => (string) Str::uuid(),
            'type' => 'inventory.invalid_item',
            'detector' => 'watchdog.invalid_item',
            'severity' => 'high',
            'occurred_at' => $occurredAt,
            'player_uuid' => null,
            'player_name' => null,
            'title' => 'Invalid item detected',
            'description' => 'An invalid item was detected.',
            'deduplication_key' => (string) Str::uuid(),
            'active_deduplication_key' => (string) Str::uuid(),
            'evidence' => ['item' => 'unknown'],
            'status' => 'open',
            'assigned_to' => null,
            'occurrence_count' => 1,
            'first_seen_at' => $occurredAt,
            'last_seen_at' => $occurredAt,
            'closed_at' => null,
            'closed_by' => null,
            'resolution_reason' => null,
        ];
    }
}
