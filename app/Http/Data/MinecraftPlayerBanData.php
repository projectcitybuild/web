<?php

namespace App\Http\Data;

use App\Domains\Bans\Data\UnbanType;
use App\Models\GamePlayerBan;
use Carbon\CarbonInterface;
use Dedoc\Scramble\Attributes\SchemaName;
use Spatie\LaravelData\Data;

#[SchemaName('MinecraftPlayerBanData')]
class MinecraftPlayerBanData extends Data
{
    public function __construct(
        public int $id,
        public int $banned_player_id,
        public string $banned_alias_at_time,
        public ?int $banner_player_id,
        public ?string $reason,
        public ?string $additional_info,
        public ?string $expires_at,
        public ?string $created_at,
        public ?string $updated_at,
        public ?string $unbanned_at,
        public ?int $unbanner_player_id,
        public ?string $unban_type,
    ) {}

    public static function fromModel(GamePlayerBan $ban): self
    {
        return new self(
            id: $ban->id,
            banned_player_id: $ban->banned_player_id,
            banned_alias_at_time: $ban->banned_alias_at_time,
            banner_player_id: $ban->banner_player_id,
            reason: $ban->reason,
            additional_info: $ban->additional_info,
            expires_at: self::dateToJson($ban->expires_at),
            created_at: self::dateToJson($ban->created_at),
            updated_at: self::dateToJson($ban->updated_at),
            unbanned_at: self::dateToJson($ban->unbanned_at),
            unbanner_player_id: $ban->unbanner_player_id,
            unban_type: $ban->unban_type instanceof UnbanType ? $ban->unban_type->value : null,
        );
    }

    private static function dateToJson(?CarbonInterface $date): ?string
    {
        return $date?->toJSON();
    }
}
