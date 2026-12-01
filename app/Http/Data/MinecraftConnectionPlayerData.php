<?php

namespace App\Http\Data;

use App\Models\Account;
use App\Models\MinecraftPlayer;
use App\Models\PlayerOpElevation;
use Dedoc\Scramble\Attributes\SchemaName;
use Spatie\LaravelData\Data;

#[SchemaName('MinecraftConnectionPlayerData')]
class MinecraftConnectionPlayerData extends Data
{
    /** @var list<MinecraftConnectionRoleData> */
    public array $roles;

    /** @var list<MinecraftConnectionBadgeData> */
    public array $badges;

    public function __construct(
        public ?Account $account,
        public MinecraftPlayer $player,
        array $roles,
        array $badges,
        public ?PlayerOpElevation $elevation,
    ) {
        $this->roles = $roles;
        $this->badges = $badges;
    }
}
