<?php

namespace App\Domains\Bans\Services;

use App\Core\Domains\MinecraftUUID\Data\MinecraftUUID;
use App\Domains\Bans\Data\CreatePlayerBan;
use App\Domains\Bans\Data\UnbanType;
use App\Domains\Bans\Data\UpdatePlayerBan;
use App\Domains\Bans\Exceptions\AlreadyBannedException;
use App\Domains\MinecraftEventBus\Events\MinecraftUuidBanned;
use App\Models\GamePlayerBan;
use App\Models\MinecraftPlayer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpException;

class PlayerBanService
{
    public function __construct(
        private readonly ServerBanStateService $serverBanStateService,
    ) {}

    public function store(CreatePlayerBan $req): GamePlayerBan
    {
        return $this->serverBanStateService->applyAdminMutation(
            [$req->bannedUuid->full()],
            fn (): GamePlayerBan => $this->create($req),
        );
    }

    public function storeFromServerEvent(CreatePlayerBan $req): GamePlayerBan
    {
        return $this->create($req);
    }

    private function create(CreatePlayerBan $req): GamePlayerBan
    {
        return DB::transaction(function () use ($req): GamePlayerBan {
            $bannedPlayer = MinecraftPlayer::firstOrCreate($req->bannedUuid, alias: $req->bannedAlias);

            throw_if(
                GamePlayerBan::whereBannedPlayer($bannedPlayer)
                    ->active()
                    ->exists(),
                new AlreadyBannedException('UUID already banned ('.$req->bannedUuid.')'),
            );

            $bannerPlayer = optional(
                $req->bannerUuid,
                fn ($uuid) => MinecraftPlayer::firstOrCreate($uuid, alias: $req->bannerAlias),
            );
            $unbannerPlayer = optional(
                $req->unbannerUuid,
                fn ($uuid) => MinecraftPlayer::firstOrCreate($uuid, alias: $req->unbannerAlias),
            );

            $ban = GamePlayerBan::create([
                'banned_player_id' => $bannedPlayer->id,
                'banned_alias_at_time' => $req->bannedAlias,
                'banner_player_id' => $bannerPlayer?->id,
                'reason' => $req->reason,
                'additional_info' => $req->additionalInfo,
                'expires_at' => $req->expiresAt,
                'created_at' => $req->createdAt,
                'unbanned_at' => $req->unbannedAt,
                'unbanner_player_id' => $unbannerPlayer?->id,
                'unban_type' => $req->unbanType,
            ]);
            $ban->load('bannedPlayer', 'bannerPlayer', 'unbannerPlayer');

            Log::info('Created UUID ban', ['ban' => $ban]);

            MinecraftUuidBanned::dispatch($ban);

            return $ban;
        });
    }

    public function update(UpdatePlayerBan $req): GamePlayerBan
    {
        $existingBan = GamePlayerBan::with('bannedPlayer')->findOrFail($req->id);
        $existingUuid = $this->fullUuid($existingBan->bannedPlayer->uuid);
        $updatedUuid = strtolower($req->bannedUuid->full());

        $operation = function () use ($req, $existingUuid): GamePlayerBan {
            return DB::transaction(function () use ($req, $existingUuid): GamePlayerBan {
                $ban = GamePlayerBan::query()
                    ->whereKey($req->id)
                    ->lockForUpdate()
                    ->firstOrFail();
                $ban->load('bannedPlayer');

                if ($this->fullUuid($ban->bannedPlayer->uuid) !== $existingUuid) {
                    throw new HttpException(409, 'The ban changed while it was being updated. Please retry.');
                }

                $bannedPlayer = MinecraftPlayer::firstOrCreate($req->bannedUuid, alias: $req->bannedAlias);

                $bannerPlayer = optional(
                    $req->bannerUuid,
                    fn ($uuid) => MinecraftPlayer::firstOrCreate($uuid, alias: $req->bannerAlias),
                );
                $unbannerPlayer = optional(
                    $req->unbannerUuid,
                    fn ($uuid) => MinecraftPlayer::firstOrCreate($uuid, alias: $req->unbannerAlias),
                );

                $prevBan = $ban;

                $ban->fill([
                    'banned_player_id' => $bannedPlayer->id,
                    'banned_alias_at_time' => $req->bannedAlias,
                    'banner_player_id' => $bannerPlayer?->id,
                    'reason' => $req->reason,
                    'additional_info' => $req->additionalInfo,
                    'expires_at' => $req->expiresAt,
                    'created_at' => $req->createdAt,
                    'updated_at' => now(),
                    'unbanned_at' => $req->unbannedAt,
                    'unbanner_player_id' => $unbannerPlayer?->id,
                    'unban_type' => $req->unbanType?->value,
                ]);
                $ban->save();
                $ban->load('bannedPlayer', 'bannerPlayer', 'unbannerPlayer');

                Log::info('Updated UUID ban', ['current_ban' => $prevBan, 'updated_ban' => $ban]);

                MinecraftUuidBanned::dispatch($ban);

                return $ban;
            });
        };

        return $this->serverBanStateService->applyAdminMutation(
            [$existingUuid, $updatedUuid],
            $operation,
        );
    }

    public function unbanByUuid(
        MinecraftUUID $bannedUuid,
        string $bannedAlias,
        ?MinecraftUUID $unbannerUuid,
        ?string $unbannerAlias,
        Carbon $unbannedAt,
    ): ?GamePlayerBan {
        return DB::transaction(function () use (
            $bannedUuid,
            $bannedAlias,
            $unbannerUuid,
            $unbannerAlias,
            $unbannedAt,
        ): ?GamePlayerBan {
            $bannedPlayer = MinecraftPlayer::firstOrCreate($bannedUuid, alias: $bannedAlias);
            $ban = GamePlayerBan::whereBannedPlayer($bannedPlayer)
                ->active()
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if ($ban === null) {
                return null;
            }

            $unbannerPlayer = optional(
                $unbannerUuid,
                fn ($uuid) => MinecraftPlayer::firstOrCreate($uuid, alias: $unbannerAlias),
            );
            $ban->fill([
                'unbanned_at' => $unbannedAt,
                'unbanner_player_id' => $unbannerPlayer?->id,
                'unban_type' => UnbanType::MANUAL->value,
                'updated_at' => now(),
            ]);
            $ban->save();
            $ban->load('bannedPlayer', 'bannerPlayer', 'unbannerPlayer');

            Log::info('Unbanned UUID', ['ban' => $ban]);

            return $ban;
        });
    }

    public function delete(int $id): void
    {
        $existingBan = GamePlayerBan::with('bannedPlayer')->findOrFail($id);
        $existingUuid = $this->fullUuid($existingBan->bannedPlayer->uuid);

        $operation = function () use ($id, $existingUuid): void {
            DB::transaction(function () use ($id, $existingUuid): void {
                $ban = GamePlayerBan::query()
                    ->whereKey($id)
                    ->lockForUpdate()
                    ->firstOrFail();
                $ban->load('bannedPlayer');

                if ($this->fullUuid($ban->bannedPlayer->uuid) !== $existingUuid) {
                    throw new HttpException(409, 'The ban changed while it was being deleted. Please retry.');
                }

                $ban->delete();
                Log::info('Deleted UUID ban', ['ban' => $ban]);
            });
        };

        $this->serverBanStateService->applyAdminMutation([$existingUuid], $operation);
    }

    public function allForUuid(MinecraftUUID $playerUuid, bool $onlyActive): Collection
    {
        $player = MinecraftPlayer::whereUuid($playerUuid)->first();
        if ($player === null) {
            return collect();
        }
        return GamePlayerBan::whereBannedPlayer($player)
            ->when($onlyActive, fn ($q) => $q->active())
            ->get();
    }

    public function firstActive(MinecraftPlayer $player): ?GamePlayerBan
    {
        return GamePlayerBan::whereBannedPlayer($player)
            ->active()
            ->first();
    }

    private function fullUuid(string|MinecraftUUID $uuid): string
    {
        $uuid = $uuid instanceof MinecraftUUID ? $uuid : new MinecraftUUID($uuid);

        return strtolower($uuid->full());
    }
}
