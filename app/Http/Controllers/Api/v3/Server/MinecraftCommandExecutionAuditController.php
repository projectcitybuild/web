<?php

namespace App\Http\Controllers\Api\v3\Server;

use App\Core\Domains\MinecraftUUID\Rules\MinecraftUUIDRule;
use App\Domains\Commands\Data\CommandActorType;
use App\Domains\Commands\Data\CommandExecutionEventData;
use App\Domains\Commands\Data\CommandExecutionOutcome;
use App\Domains\Commands\Services\CommandExecutionIngestionService;
use App\Http\Middleware\RequireServerToken;
use Dedoc\Scramble\Attributes\Response as ScrambleResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class MinecraftCommandExecutionAuditController
{
    /**
     * @response array{accepted: int, duplicated: int, rejected: int, errors: array<string, list<string>>}
     */
    #[ScrambleResponse(
        status: 422,
        description: 'The batch was rejected.',
        type: 'array{message: string, accepted: int, duplicated: int, rejected: int, errors: array<string, list<string>>}',
    )]
    public function store(Request $request, CommandExecutionIngestionService $ingestionService): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'events' => ['required', 'array', 'min:1', 'max:500'],
            'events.*' => ['required', 'array:id,player_uuid,elevation_id,world_uuid,actor_type,command_root,command_input,x,y,z,pitch,yaw,was_op,outcome,created_at'],
            'events.*.id' => ['required', 'uuid'],
            'events.*.player_uuid' => ['nullable', new MinecraftUUIDRule],
            'events.*.elevation_id' => ['nullable', 'integer', 'min:1'],
            'events.*.world_uuid' => ['sometimes', 'nullable', 'uuid'],
            'events.*.actor_type' => ['required', Rule::enum(CommandActorType::class)],
            'events.*.command_root' => ['required', 'string', 'max:255'],
            'events.*.command_input' => ['nullable', 'string', 'max:16383'],
            'events.*.x' => ['sometimes', 'nullable', 'numeric'],
            'events.*.y' => ['sometimes', 'nullable', 'numeric'],
            'events.*.z' => ['sometimes', 'nullable', 'numeric'],
            'events.*.pitch' => ['sometimes', 'nullable', 'numeric'],
            'events.*.yaw' => ['sometimes', 'nullable', 'numeric'],
            'events.*.was_op' => ['required', 'boolean'],
            'events.*.outcome' => ['present', 'nullable', Rule::enum(CommandExecutionOutcome::class)],
            'events.*.created_at' => ['required', 'date'],
        ]);

        if ($validator->fails()) {
            $events = $request->input('events');

            return response()->json([
                'message' => 'The given data was invalid.',
                'accepted' => 0,
                'duplicated' => 0,
                'rejected' => is_array($events) ? count($events) : 1,
                'errors' => $validator->errors(),
            ], JsonResponse::HTTP_UNPROCESSABLE_ENTITY);
        }

        $events = array_map(
            fn (array $event): CommandExecutionEventData => CommandExecutionEventData::fromValidatedRequest($event),
            $validator->validated()['events'],
        );
        $serverId = (int) $request->attributes->get(RequireServerToken::SERVER_ID_ATTRIBUTE);
        $result = $ingestionService->ingest($events, $serverId);

        if ($result['rejected'] > 0) {
            return response()->json([
                'message' => 'The given data was invalid.',
                ...$result,
            ], JsonResponse::HTTP_UNPROCESSABLE_ENTITY);
        }

        return response()->json($result, JsonResponse::HTTP_OK);
    }
}
