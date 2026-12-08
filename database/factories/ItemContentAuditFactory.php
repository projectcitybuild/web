<?php

namespace Database\Factories;

use App\Models\ItemContentAudit;
use App\Models\ItemContentVersion;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ItemContentAudit>
 */
class ItemContentAuditFactory extends Factory
{
    public function definition(): array
    {
        $version = ItemContentVersion::factory()->create();

        return [
            'id' => (string) Str::uuid(),
            'server_id' => $version->server_id,
            'event_id' => (string) Str::uuid(),
            'occurred_at' => now(),
            'player_uuid' => '123e4567-e89b-12d3-a456-426614174000',
            'player_name' => 'ExamplePlayer',
            'content_version_id' => $version->id,
            'object_type' => $version->content_type->value,
            'metadata' => ['page_count' => 1],
            'security_alert_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }
}
