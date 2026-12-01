<?php

namespace App\Domains\Commands\Data;

use Carbon\CarbonImmutable;

final readonly class CommandExecutionEventData
{
    public function __construct(
        public string $id,
        public ?string $playerUuid,
        public ?int $elevationId,
        public CommandActorType $actorType,
        public string $commandRoot,
        public ?string $commandInput,
        public bool $wasOp,
        public ?CommandExecutionOutcome $outcome,
        public CarbonImmutable $createdAt,
    ) {}

    /**
     * @param  array{
     *     id: string,
     *     player_uuid?: ?string,
     *     elevation_id?: int|string|null,
     *     actor_type: string,
     *     command_root: string,
     *     command_input?: ?string,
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
            actorType: CommandActorType::from($validated['actor_type']),
            commandRoot: $validated['command_root'],
            commandInput: $validated['command_input'] ?? null,
            wasOp: (bool) $validated['was_op'],
            outcome: $validated['outcome'] !== null
                ? CommandExecutionOutcome::from($validated['outcome'])
                : null,
            createdAt: CarbonImmutable::parse($validated['created_at']),
        );
    }
}
