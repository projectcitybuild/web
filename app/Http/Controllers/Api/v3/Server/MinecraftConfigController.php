<?php

namespace App\Http\Controllers\Api\v3\Server;

use App\Http\Controllers\ApiController;
use App\Http\Data\MinecraftConfigApiData;
use App\Models\MinecraftConfig;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Http\Request;

final class MinecraftConfigController extends ApiController
{
    /**
     * @response array{
     *     id: int|null,
     *     config: array{
     *         localization?: array{time_zone?: string, locale?: string},
     *         chat?: array{badge_icon?: string, staff_channel?: string},
     *         warps?: array{items_per_page?: int},
     *         integrations?: array{dynmap_warp_icon_name?: string, dynmap_spawn_icon_name?: string},
     *         announcements?: array{interval_in_mins?: int, messages?: list<string>},
     *         messages?: array{join?: string, leave?: string, first_time_join?: string, welcome?: string},
     *         motd?: string,
     *         tab?: array{header?: list<string>, footer?: list<string>, player?: string, player_column_length?: int},
     *         server_links?: array{website?: string, custom?: array<string, string>},
     *         hub?: array{world_id: string, x: float, y: float, z: float, yaw: float, pitch: float}|null,
     *         emojis?: array<string, string>,
     *         manage_base_url?: string,
     *         stat_collection_interval_seconds?: int
     *     }|null,
     *     version: int|null,
     *     created_at: string|null,
     *     updated_at: string|null,
     *     deleted_at: string|null
     * }
     */
    #[OpenApiResponse(status: 200, description: '`MinecraftConfigApiData`')]
    public function __invoke(Request $request): MinecraftConfigApiData
    {
        $config = MinecraftConfig::byLatest()->first();

        return MinecraftConfigApiData::fromModel($config);
    }
}
