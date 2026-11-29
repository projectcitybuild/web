<?php

namespace App\Http\Controllers\Api\v3\Server;

use App\Core\Domains\MinecraftUUID\Data\MinecraftUUID;
use App\Core\Domains\MinecraftUUID\Rules\MinecraftUUIDRule;
use App\Domains\Analytics\Services\GeoIpCountryLookup;
use App\Domains\Badges\UseCases\GetBadges;
use App\Domains\Bans\Services\IPBanService;
use App\Domains\Bans\Services\PlayerBanService;
use App\Domains\Roles\Services\PlayerRolesAggregator;
use App\Http\Controllers\ApiController;
use App\Models\MinecraftPlayer;
use App\Models\MinecraftPlayerIp;
use App\Models\PlayerOpElevation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class MinecraftConnectionAuthController extends ApiController
{
    public function __construct(
        private readonly PlayerRolesAggregator $playerRolesAggregator,
        private readonly PlayerBanService $playerBanService,
        private readonly IPBanService $ipBanService,
        private readonly GetBadges $getBadges,
        private readonly GeoIpCountryLookup $geoIpCountryLookup,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $validated = collect($request->validate([
            'uuid' => ['required', new MinecraftUUIDRule],
            'alias' => 'nullable',
            'ip' => 'ip',
        ]));

        $now = now();
        $uuid = MinecraftUUID::tryParse($validated->get('uuid'));
        $player = MinecraftPlayer::firstOrCreate($uuid, alias: $validated->get('alias'));
        $player->load(['account.roles', 'account.donationPerks.donationTier.role']);
        $player->last_connected_at = $now;

        $playerData = null;
        $bans = $this->getBans(player: $player, ip: $validated->get('ip'));
        if ($bans === null) {
            // Only update `last_seen_at` if the user has joined the server at least once.
            // This keeps the field `null` so that clients can determine whether this is a
            // first-time joiner. All users have their `last_seen_at` updated on disconnect.
            if ($player->last_seen_at !== null) {
                $player->last_seen_at = $now;
            }
            $playerData = $this->getPlayerData($player);
        }
        $player->save();

        $ip = $validated['ip'] ?? '';
        if (! empty($ip)) {
            // Insert or update (and increment times_connected)
            MinecraftPlayerIp::upsert(
                values: [
                    [
                        'player_id' => $player->id,
                        'ip' => $ip,
                        'times_connected' => 1,
                    ],
                ],
                uniqueBy: ['player_id', 'ip'],
                update: [
                    'times_connected' => DB::raw('times_connected + 1'),
                    'updated_at',
                ],
            );

            try {
                $countryCode = $this->geoIpCountryLookup->lookup($ip);

                if ($countryCode !== null) {
                    $activityDate = $now->copy()->setTimezone('UTC')->toDateString();

                    DB::table('minecraft_player_country_activity')->upsert(
                        values: [
                            [
                                'player_id' => $player->id,
                                'country_code' => $countryCode,
                                'activity_date' => $activityDate,
                                'connections' => 1,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ],
                        ],
                        uniqueBy: ['player_id', 'country_code', 'activity_date'],
                        update: [
                            'connections' => DB::raw('connections + 1'),
                            'updated_at',
                        ],
                    );
                }
            } catch (Throwable $exception) {
                Log::warning('Player country activity could not be recorded.', [
                    'player_id' => $player->id,
                    'exception' => $exception::class,
                ]);
            }
        }

        return response()->json([
            'bans' => $bans,
            'player' => $playerData,
        ]);
    }

    private function getBans(MinecraftPlayer $player, ?string $ip): ?array
    {
        $ipBan = optional($ip, fn ($ip) => $this->ipBanService->find(ip: $ip));
        $uuidBan = optional($player, fn ($player) => $this->playerBanService->firstActive($player));

        if ($ipBan === null && $uuidBan === null) {
            return null;
        }
        return [
            'uuid' => $uuidBan,
            'ip' => $ipBan,
        ];
    }

    private function getPlayerData(MinecraftPlayer $player): array
    {
        $account = $player->account;

        $elevation = PlayerOpElevation::where('player_id', $player->id)
            ->whereActive()
            ->first();

        return [
            'account' => $account?->withoutRelations(),
            'player' => $player->withoutRelations(),
            'roles' => optional($account, fn ($it) => $this->playerRolesAggregator->get($it)) ?? collect(),
            'badges' => optional($player, fn ($it) => $this->getBadges->execute($it)) ?? collect(),
            'elevation' => $elevation,
        ];
    }
}
