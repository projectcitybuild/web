<?php

namespace App\Http\Requests\Api\v3\Server;

use App\Http\Data\MinecraftPlayerStatsData;
use Illuminate\Foundation\Http\FormRequest;

final class StoreMinecraftStatsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            /**
             * @var array<string, MinecraftPlayerStatsData>
             */
            'players' => ['required', 'array'],
            /** @ignoreParam */
            'players.*.afk_time' => ['sometimes', 'integer', 'gte:0'],
            /** @ignoreParam */
            'players.*.blocks_placed' => ['sometimes', 'integer', 'gte:0'],
            /** @ignoreParam */
            'players.*.blocks_destroyed' => ['sometimes', 'integer', 'gte:0'],
            /** @ignoreParam */
            'players.*.blocks_travelled' => ['sometimes', 'integer', 'gte:0'],
            /** @ignoreParam */
            'players.*.deaths' => ['sometimes', 'integer', 'gte:0'],
            /** @ignoreParam */
            'players.*.mob_kills' => ['sometimes', 'integer', 'gte:0'],
            /** @ignoreParam */
            'players.*.player_kills' => ['sometimes', 'integer', 'gte:0'],
        ];
    }

    /**
     * @return array<string, MinecraftPlayerStatsData>
     */
    public function playerStats(): array
    {
        return collect($this->validated('players'))
            ->map(fn (array $stats) => MinecraftPlayerStatsData::from($stats))
            ->all();
    }
}
