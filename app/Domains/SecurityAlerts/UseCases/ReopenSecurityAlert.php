<?php

namespace App\Domains\SecurityAlerts\UseCases;

use App\Domains\SecurityAlerts\Data\SecurityAlertStatus;
use App\Domains\SecurityAlerts\Services\SecurityAlertActivityRecorder;
use App\Models\Account;
use App\Models\SecurityAlert;
use Illuminate\Validation\ValidationException;

final class ReopenSecurityAlert
{
    public function __construct(
        private SecurityAlertActivityRecorder $activityRecorder,
    ) {}

    /**
     * The deduplication key is only re-activated when no other open or investigating alert already holds it.
     *
     * @throws ValidationException if the alert is not closed
     */
    public function execute(SecurityAlert $securityAlert, Account $account): void
    {
        $this->activityRecorder->record($securityAlert, $account, 'reopened', function (SecurityAlert $alert): ?array {
            if ($alert->status !== SecurityAlertStatus::CLOSED) {
                throw ValidationException::withMessages([
                    'status' => 'Only closed alerts can be reopened.',
                ]);
            }

            $previousReason = $alert->resolution_reason?->value;
            $hasActiveMatch = SecurityAlert::query()
                ->where('active_deduplication_key', $alert->deduplication_key)
                ->whereIn('status', [
                    SecurityAlertStatus::OPEN->value,
                    SecurityAlertStatus::INVESTIGATING->value,
                ])
                ->where('id', '!=', $alert->id)
                ->exists();

            $alert->forceFill([
                'status' => SecurityAlertStatus::OPEN,
                'active_deduplication_key' => $hasActiveMatch ? null : $alert->deduplication_key,
                'closed_at' => null,
                'closed_by' => null,
                'resolution_reason' => null,
            ]);

            return ['previous_resolution_reason' => $previousReason];
        });
    }
}
