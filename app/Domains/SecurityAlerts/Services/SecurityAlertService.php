<?php

namespace App\Domains\SecurityAlerts\Services;

use App\Domains\SecurityAlerts\Data\SecurityAlertData;
use App\Domains\SecurityAlerts\Data\SecurityAlertStatus;
use App\Domains\SecurityAlerts\Notifications\SecurityAlertCreatedNotification;
use App\Models\SecurityAlert;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class SecurityAlertService
{
    public const EVENT_TYPE = 'minecraft.security_alert';

    public function createOrGroup(int $serverId, SecurityAlertData $data): SecurityAlert
    {
        try {
            [$alert, $created] = DB::transaction(
                fn (): array => $this->persist($serverId, $data),
                attempts: 5,
            );
        } catch (QueryException $exception) {
            if (! $this->isConstraintViolation($exception)) {
                throw $exception;
            }

            $existingEvent = SecurityAlert::query()
                ->where('server_id', $serverId)
                ->where('event_id', $data->eventId)
                ->first();

            if ($existingEvent !== null) {
                return $existingEvent;
            }

            // A concurrent event may have claimed this deduplication key.
            // Retry in a fresh transaction to group with it.
            [$alert, $created] = DB::transaction(
                fn (): array => $this->persist($serverId, $data),
                attempts: 5,
            );
        }

        if ($created) {
            $webhook = $alert->routeNotificationForDiscord();

            if (! is_string($webhook) || trim($webhook) === '') {
                Log::warning('A security alert was persisted without a Discord notification channel.', [
                    'alert_id' => $alert->id,
                    'severity' => $alert->severity->value,
                ]);
            } else {
                $alert->notify((new SecurityAlertCreatedNotification($alert->id))->afterCommit());
            }
        }

        return $alert;
    }

    /**
     * @return array{SecurityAlert, bool}
     */
    private function persist(int $serverId, SecurityAlertData $data): array
    {
        $existingEvent = SecurityAlert::query()
            ->where('server_id', $serverId)
            ->where('event_id', $data->eventId)
            ->lockForUpdate()
            ->first();

        if ($existingEvent !== null) {
            return [$existingEvent, false];
        }

        $groupedAlert = SecurityAlert::query()
            ->where('server_id', $serverId)
            ->where('active_deduplication_key', $data->deduplicationKey)
            ->whereIn('status', [
                SecurityAlertStatus::OPEN->value,
                SecurityAlertStatus::INVESTIGATING->value,
            ])
            ->lockForUpdate()
            ->first();

        if ($groupedAlert !== null) {
            $groupedAlert->forceFill([
                'occurrence_count' => $groupedAlert->occurrence_count + 1,
                'first_seen_at' => min($groupedAlert->first_seen_at, $data->occurredAt),
                'last_seen_at' => max($groupedAlert->last_seen_at, $data->occurredAt),
            ])->save();

            return [$groupedAlert, false];
        }

        return [
            SecurityAlert::query()->create([
                'id' => (string) Str::uuid(),
                'server_id' => $serverId,
                'event_id' => $data->eventId,
                'type' => $data->type,
                'detector' => $data->detector,
                'severity' => $data->severity,
                'occurred_at' => $data->occurredAt,
                'player_uuid' => $data->playerUuid,
                'player_name' => $data->playerName,
                'title' => $data->title,
                'description' => $data->description,
                'deduplication_key' => $data->deduplicationKey,
                'active_deduplication_key' => $data->deduplicationKey,
                'evidence' => $data->evidence,
                'status' => SecurityAlertStatus::OPEN,
                'occurrence_count' => 1,
                'first_seen_at' => $data->occurredAt,
                'last_seen_at' => $data->occurredAt,
            ]),
            true,
        ];
    }

    private function isConstraintViolation(QueryException $exception): bool
    {
        $sqlState = $exception->errorInfo[0] ?? (string) $exception->getCode();
        $driverCode = $exception->errorInfo[1] ?? null;

        return in_array($sqlState, ['23000', '23505'], true)
            || in_array($driverCode, [19, 1062], true);
    }
}
