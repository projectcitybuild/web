<?php

namespace App\Console\Commands;

use App\Domains\SecurityAlerts\Jobs\ProcessSecurityAlertJob;
use App\Domains\SecurityAlerts\Services\SecurityAlertService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;

#[Signature('server-events:recover-security-alerts')]
#[Description('Recover reserved security alerts that were not processed')]
final class RecoverServerEventSecurityAlerts extends Command
{
    public function handle(): int
    {
        DB::table('server_event_receipts')
            ->where('event_type', SecurityAlertService::EVENT_TYPE)
            ->whereNull('response_body')
            ->whereNotNull('processing_payload')
            ->where('updated_at', '<=', now()->subMinutes(5))
            ->orderBy('created_at')
            ->limit(100)
            ->get()
            ->each(function (object $receipt): void {
                $claimed = DB::table('server_event_receipts')
                    ->where('server_id', $receipt->server_id)
                    ->where('event_type', $receipt->event_type)
                    ->where('event_id', $receipt->event_id)
                    ->whereNull('response_body')
                    ->where('updated_at', $receipt->updated_at)
                    ->update(['updated_at' => now()]);

                if ($claimed !== 1) {
                    return;
                }

                $payload = json_decode($receipt->processing_payload, true, flags: JSON_THROW_ON_ERROR);
                Bus::dispatch(ProcessSecurityAlertJob::fromReservedPayload(
                    serverId: (int) $receipt->server_id,
                    eventId: $receipt->event_id,
                    payload: $payload,
                ));
            });

        return self::SUCCESS;
    }
}
