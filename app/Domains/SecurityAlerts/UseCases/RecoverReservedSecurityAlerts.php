<?php

namespace App\Domains\SecurityAlerts\UseCases;

use App\Domains\SecurityAlerts\Jobs\ProcessSecurityAlertJob;
use App\Domains\SecurityAlerts\Services\SecurityAlertService;
use App\Domains\ServerEvents\Services\ServerEventIdempotency;
use Illuminate\Support\Facades\Bus;

final class RecoverReservedSecurityAlerts
{
    public function __construct(
        private readonly ServerEventIdempotency $serverEventIdempotency,
    ) {}

    public function execute(): void
    {
        $this->serverEventIdempotency->recoverStaleReservations(
            eventType: SecurityAlertService::EVENT_TYPE,
            process: function (object $receipt): void {
                $payload = json_decode($receipt->processing_payload, true, flags: JSON_THROW_ON_ERROR);
                Bus::dispatch(ProcessSecurityAlertJob::fromReservedPayload(
                    serverId: (int) $receipt->server_id,
                    eventId: $receipt->event_id,
                    payload: $payload,
                ));
            },
        );
    }
}
