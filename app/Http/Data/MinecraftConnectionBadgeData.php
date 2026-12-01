<?php

namespace App\Http\Data;

use Dedoc\Scramble\Attributes\SchemaName;
use Spatie\LaravelData\Data;

#[SchemaName('MinecraftConnectionBadgeData')]
class MinecraftConnectionBadgeData extends Data
{
    public function __construct(
        public string $display_name,
        public string $unicode_icon,
    ) {}
}
