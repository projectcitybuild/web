<?php

namespace App\Domains\Bans\Services;

use Closure;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ServerBanStateService
{
    /**
     * @param  array<string, mixed>  $payload
     * @param  Closure(): array<string, mixed>  $operation
     * @return array<string, mixed>
     */
    public function apply(
        int $serverId,
        string $bannedUuid,
        int $stateVersion,
        bool $isBanned,
        string $eventType,
        array $payload,
        bool $versioned,
        Closure $operation,
    ): array {
        return DB::transaction(function () use (
            $serverId,
            $bannedUuid,
            $stateVersion,
            $isBanned,
            $eventType,
            $payload,
            $versioned,
            $operation,
        ): array {
            $payloadHash = $this->payloadHash($eventType, $payload);

            DB::table('server_ban_states')->insertOrIgnore([
                'server_id' => $serverId,
                'banned_uuid' => strtolower($bannedUuid),
                'state_version' => -1,
                'is_banned' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $state = DB::table('server_ban_states')
                ->where('server_id', $serverId)
                ->where('banned_uuid', strtolower($bannedUuid))
                ->lockForUpdate()
                ->first();

            if ($state === null) {
                throw new HttpException(503, 'Could not reserve the ban state for processing.');
            }

            if ($stateVersion < $state->state_version) {
                return ['status' => 'stale', 'state_version' => (int) $state->state_version];
            }

            if ($stateVersion === (int) $state->state_version) {
                if ($state->payload_hash === null || ! hash_equals($state->payload_hash, $payloadHash)) {
                    throw new HttpException(409, 'The ban state version was already used with a different payload.');
                }

                if ($state->response_body === null) {
                    throw new HttpException(503, 'The original ban state result is not available.');
                }

                return json_decode($state->response_body, true, flags: JSON_THROW_ON_ERROR);
            }

            $result = $operation();
            $response = $versioned
                ? [
                    'status' => 'applied',
                    'state_version' => $stateVersion,
                    ...($isBanned ? ['ban' => $result] : []),
                ]
                : $result;

            DB::table('server_ban_states')
                ->where('server_id', $serverId)
                ->where('banned_uuid', strtolower($bannedUuid))
                ->update([
                    'state_version' => $stateVersion,
                    'is_banned' => $isBanned,
                    'payload_hash' => $payloadHash,
                    'response_body' => json_encode(
                        $response,
                        JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES,
                    ),
                    'updated_at' => now(),
                ]);

            return $response;
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function payloadHash(string $eventType, array $payload): string
    {
        return hash('sha256', json_encode(
            [
                'event_type' => $eventType,
                'payload' => $this->sortKeysRecursively($payload),
            ],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES,
        ));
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
