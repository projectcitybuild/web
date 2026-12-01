<?php

namespace App\Domains\Commands\Data;

use Carbon\CarbonImmutable;

final readonly class CommandExecutionEventData
{
    public function __construct(
        public string $id,
        public ?string $playerUuid,
        public ?int $elevationId,
        public ?string $worldUuid,
        public CommandActorType $actorType,
        public string $commandRoot,
        public ?string $commandInput,
        public ?float $x,
        public ?float $y,
        public ?float $z,
        public ?float $pitch,
        public ?float $yaw,
        public bool $wasOp,
        public ?CommandExecutionOutcome $outcome,
        public CarbonImmutable $createdAt,
    ) {}

    /**
     * @param  array{
     *     id: string,
     *     player_uuid?: ?string,
     *     elevation_id?: int|string|null,
     *     world_uuid?: ?string,
     *     actor_type: string,
     *     command_root: string,
     *     command_input?: ?string,
     *     x?: int|float|string|null,
     *     y?: int|float|string|null,
     *     z?: int|float|string|null,
     *     pitch?: int|float|string|null,
     *     yaw?: int|float|string|null,
     *     was_op: bool|int|string,
     *     outcome: ?string,
     *     created_at: string
     * }  $validated
     */
    public static function fromValidatedRequest(array $validated): self
    {
        return new self(
            id: $validated['id'],
            playerUuid: $validated['player_uuid'] ?? null,
            elevationId: isset($validated['elevation_id']) ? (int) $validated['elevation_id'] : null,
            worldUuid: $validated['world_uuid'] ?? null,
            actorType: CommandActorType::from($validated['actor_type']),
            commandRoot: $validated['command_root'],
            commandInput: $validated['command_input'] ?? null,
            x: isset($validated['x']) ? (float) $validated['x'] : null,
            y: isset($validated['y']) ? (float) $validated['y'] : null,
            z: isset($validated['z']) ? (float) $validated['z'] : null,
            pitch: isset($validated['pitch']) ? (float) $validated['pitch'] : null,
            yaw: isset($validated['yaw']) ? (float) $validated['yaw'] : null,
            wasOp: (bool) $validated['was_op'],
            outcome: $validated['outcome'] !== null
                ? CommandExecutionOutcome::from($validated['outcome'])
                : null,
            createdAt: CarbonImmutable::parse($validated['created_at']),
        );
    }
}
