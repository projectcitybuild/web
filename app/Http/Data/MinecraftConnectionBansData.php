<?php

namespace App\Http\Data;

use App\Models\GameIPBan;
use Dedoc\Scramble\Attributes\SchemaName;
use Spatie\LaravelData\Data;

#[SchemaName('MinecraftConnectionBansData')]
class MinecraftConnectionBansData extends Data
{
    public function __construct(
        public ?MinecraftPlayerBanData $uuid,
        public ?GameIPBan $ip,
    ) {}
}
