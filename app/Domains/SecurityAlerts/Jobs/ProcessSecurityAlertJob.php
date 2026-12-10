<?php

namespace App\Domains\SecurityAlerts\Jobs;

use App\Core\Data\JobQueue;
use App\Domains\SecurityAlerts\Data\SecurityAlertData;
use App\Domains\SecurityAlerts\Services\SecurityAlertService;
use App\Domains\ServerEvents\Services\ServerEventIdempotency;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

final class ProcessSecurityAlertJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;
    public array $backoff = [5, 30, 120];

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public int $serverId,
        public string $eventId,
        public array $payload,
    ) {
        $this->onQueue(JobQueue::CRITICAL->value);
    }

    public function handle(
        ServerEventIdempotency $idempotency,
        SecurityAlertService $securityAlertService,
    ): void {
        $idempotency->executeReserved(
            serverId: $this->serverId,
            eventType: SecurityAlertService::EVENT_TYPE,
            eventId: $this->eventId,
            payload: $this->payload,
            operation: function () use ($securityAlertService): array {
                $alert = $securityAlertService->createOrGroup(
                    SecurityAlertData::fromPayload($this->eventId, $this->payload),
                );
                return [
                    'status' => 'ingested',
                    'alert_id' => $alert->id,
                ];
            },
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromReservedPayload(
        int $serverId,
        string $eventId,
        array $payload,
    ): self {
        return new self($serverId, $eventId, $payload);
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Security alert ingestion job exhausted its retries.', [
            'server_id' => $this->serverId,
            'event_id' => $this->eventId,
            'exception' => $exception,
        ]);
    }
}
