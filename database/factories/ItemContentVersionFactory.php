<?php

namespace Database\Factories;

use App\Models\ItemContentVersion;
use App\Models\Server;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ItemContentVersion>
 */
class ItemContentVersionFactory extends Factory
{
    public function definition(): array
    {
        $content = fake()->sentence();

        return [
            'id' => (string) Str::uuid(),
            'server_id' => Server::factory()->create()->id,
            'content_hash' => hash('sha256', $content),
            'content_type' => 'book',
            'content' => $content,
            'created_at' => now(),
            'last_seen_at' => now(),
            'occurrence_count' => 1,
            'scan_status' => 'pending',
            'findings' => [],
            'severity' => null,
            'content_expires_at' => null,
            'body_expired_at' => null,
            'updated_at' => now(),
        ];
    }
}
