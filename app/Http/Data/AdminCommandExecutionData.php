<?php

namespace App\Http\Data;

use App\Models\CommandExecution;
use Spatie\LaravelData\Data;

class AdminCommandExecutionData extends Data
{
    public function __construct(
        public string $id,
        public string $commandRoot,
        public ?string $commandInput,
        public ?string $worldUuid,
        public ?float $x,
        public ?float $y,
        public ?float $z,
        public ?float $pitch,
        public ?float $yaw,
        public string $actorType,
        public bool $wasOp,
        public ?string $outcome,
        public string $createdAt,
    ) {}

    public static function fromModel(CommandExecution $execution): self
    {
        return new self(
            id: $execution->id,
            commandRoot: $execution->command_root,
            commandInput: $execution->command_input,
            worldUuid: $execution->world_uuid,
            x: $execution->x,
            y: $execution->y,
            z: $execution->z,
            pitch: $execution->pitch,
            yaw: $execution->yaw,
            actorType: $execution->actor_type->value,
            wasOp: $execution->was_op,
            outcome: $execution->outcome?->value,
            createdAt: $execution->created_at->toIso8601String(),
        );
    }
}
