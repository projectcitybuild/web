<?php

namespace App\Domains\ServerEvents\Services;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ServerEventIdempotency
{
    /**
     * @param  array<string, mixed>  $payload
     * @param  Closure(): (array<string, mixed>|JsonResponse)  $operation
     */
    public function execute(
        int $serverId,
        string $eventType,
        string $eventId,
        array $payload,
        Closure $operation,
    ): JsonResponse {
        return DB::transaction(function () use ($serverId, $eventType, $eventId, $payload, $operation): JsonResponse {
            $payloadHash = hash('sha256', json_encode(
                $this->sortKeysRecursively($payload),
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES,
            ));

            $inserted = DB::table('server_event_receipts')->insertOrIgnore([
                'server_id' => $serverId,
                'event_type' => $eventType,
                'event_id' => $eventId,
                'payload_hash' => $payloadHash,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $receipt = DB::table('server_event_receipts')
                ->where('server_id', $serverId)
                ->where('event_type', $eventType)
                ->where('event_id', $eventId)
                ->lockForUpdate()
                ->first();

            if ($receipt === null) {
                throw new HttpException(503, 'Could not reserve the event for processing.');
            }

            if (! hash_equals($receipt->payload_hash, $payloadHash)) {
                Log::warning('Server event ID was reused with a different payload', [
                    'server_id' => $serverId,
                    'event_type' => $eventType,
                    'event_id' => $eventId,
                ]);
                throw new HttpException(409, 'The event ID was already used with a different payload.');
            }

            if ($inserted === 0) {
                if ($receipt->response_body === null || $receipt->response_status === null) {
                    throw new HttpException(503, 'The original event result is not available yet.');
                }

                return response()->json(
                    json_decode($receipt->response_body, true, flags: JSON_THROW_ON_ERROR),
                    $receipt->response_status,
                )->header('X-Server-Event-Replayed', 'true');
            }

            $result = $operation();
            $body = $result instanceof JsonResponse ? $result->getData(true) : $result;
            $status = $result instanceof JsonResponse ? $result->getStatusCode() : 200;
            $responseBody = json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

            DB::table('server_event_receipts')
                ->where('server_id', $serverId)
                ->where('event_type', $eventType)
                ->where('event_id', $eventId)
                ->update([
                    'response_body' => $responseBody,
                    'response_status' => $status,
                    'updated_at' => now(),
                ]);

            return response()->json($body, $status);
        });
    }

    /**
     * @param  array<mixed>  $value
     * @return array<mixed>
     */
    private function sortKeysRecursively(array $value): array
    {
        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = $this->sortKeysRecursively($item);
            }
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }
}
