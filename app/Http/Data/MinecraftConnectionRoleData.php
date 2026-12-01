<?php

namespace App\Http\Data;

use Dedoc\Scramble\Attributes\SchemaName;
use Spatie\LaravelData\Data;

#[SchemaName('MinecraftConnectionRoleData')]
class MinecraftConnectionRoleData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public ?string $minecraft_name,
        public ?string $minecraft_hover_text,
        public ?string $minecraft_display_name,
        public ?string $role_type,
        public ?int $display_priority,
    ) {}
}
