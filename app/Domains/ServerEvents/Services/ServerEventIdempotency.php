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
     * Reserve an event before dispatching asynchronous work.
     *
     * @param  array<string, mixed>  $payload
     */
    public function reserve(
        int $serverId,
        string $eventType,
        string $eventId,
        array $payload,
        ?array $processingPayload = null,
    ): ?JsonResponse {
        $payloadHash = $this->payloadHash($payload);
        $processingPayload = json_encode(
            $processingPayload ?? $payload,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES,
        );

        return DB::transaction(function () use (
            $serverId,
            $eventType,
            $eventId,
            $payloadHash,
            $processingPayload,
        ): ?JsonResponse {
            $inserted = DB::table('server_event_receipts')->insertOrIgnore([
                'server_id' => $serverId,
                'event_type' => $eventType,
                'event_id' => $eventId,
                'payload_hash' => $payloadHash,
                'processing_payload' => $processingPayload,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $receipt = $this->findReceipt($serverId, $eventType, $eventId);
            $this->assertPayloadMatches($receipt, $payloadHash, $serverId, $eventType, $eventId);

            if ($inserted === 1) {
                return null;
            }

            if ($receipt->response_body === null || $receipt->response_status === null) {
                return response()->json(['status' => 'processing'], 202)
                    ->header('X-Server-Event-Processing', 'true');
            }

            return response()->json(
                json_decode($receipt->response_body, true, flags: JSON_THROW_ON_ERROR),
                $receipt->response_status,
            )->header('X-Server-Event-Replayed', 'true');
        });
    }

    /**
     * @param  Closure(object): void  $process
     */
    public function recoverStaleReservations(string $eventType, Closure $process): int
    {
        $receipts = DB::table('server_event_receipts')
            ->where('event_type', $eventType)
            ->whereNull('response_body')
            ->whereNotNull('processing_payload')
            ->where('updated_at', '<=', now()->subMinutes(5))
            ->orderBy('created_at')
            ->limit(100)
            ->get();

        $recovered = 0;

        foreach ($receipts as $receipt) {
            $claimed = DB::table('server_event_receipts')
                ->where('server_id', $receipt->server_id)
                ->where('event_type', $receipt->event_type)
                ->where('event_id', $receipt->event_id)
                ->whereNull('response_body')
                ->where('updated_at', $receipt->updated_at)
                ->update(['updated_at' => now()]);

            if ($claimed !== 1) {
                continue;
            }

            $process($receipt);
            $recovered++;
        }

        return $recovered;
    }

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
            $payloadHash = $this->payloadHash($payload);

            $inserted = DB::table('server_event_receipts')->insertOrIgnore([
                'server_id' => $serverId,
                'event_type' => $eventType,
                'event_id' => $eventId,
                'payload_hash' => $payloadHash,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $receipt = $this->findReceipt($serverId, $eventType, $eventId);
            $this->assertPayloadMatches($receipt, $payloadHash, $serverId, $eventType, $eventId);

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
     * Process an event reserved during HTTP ingestion, atomically with its business effect.
     *
     * @param  array<string, mixed>  $payload
     * @param  Closure(): (array<string, mixed>|JsonResponse)  $operation
     */
    public function executeReserved(
        int $serverId,
        string $eventType,
        string $eventId,
        array $payload,
        Closure $operation,
    ): JsonResponse {
        if (! $this->receiptExists($serverId, $eventType, $eventId)) {
            return $this->execute($serverId, $eventType, $eventId, $payload, $operation);
        }

        return DB::transaction(function () use ($serverId, $eventType, $eventId, $payload, $operation): JsonResponse {
            $payloadHash = $this->payloadHash($payload);
            $receipt = $this->findReceipt($serverId, $eventType, $eventId);
            $this->assertPayloadMatches($receipt, $payloadHash, $serverId, $eventType, $eventId);

            if ($receipt->response_body !== null && $receipt->response_status !== null) {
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
                    'processing_payload' => null,
                    'response_body' => $responseBody,
                    'response_status' => $status,
                    'updated_at' => now(),
                ]);

            return response()->json($body, $status);
        });
    }

    private function payloadHash(array $payload): string
    {
        return hash('sha256', json_encode(
            $this->sortKeysRecursively($payload),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES,
        ));
    }

    private function receiptExists(int $serverId, string $eventType, string $eventId): bool
    {
        return DB::table('server_event_receipts')
            ->where('server_id', $serverId)
            ->where('event_type', $eventType)
            ->where('event_id', $eventId)
            ->exists();
    }

    private function findReceipt(int $serverId, string $eventType, string $eventId): object
    {
        $receipt = DB::table('server_event_receipts')
            ->where('server_id', $serverId)
            ->where('event_type', $eventType)
            ->where('event_id', $eventId)
            ->lockForUpdate()
            ->first();

        if ($receipt === null) {
            throw new HttpException(503, 'Could not reserve the event for processing.');
        }

        return $receipt;
    }

    private function assertPayloadMatches(
        object $receipt,
        string $payloadHash,
        int $serverId,
        string $eventType,
        string $eventId,
    ): void {
        if (hash_equals($receipt->payload_hash, $payloadHash)) {
            return;
        }

        Log::warning('Server event ID was reused with a different payload', [
            'server_id' => $serverId,
            'event_type' => $eventType,
            'event_id' => $eventId,
        ]);
        throw new HttpException(409, 'The event ID was already used with a different payload.');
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
