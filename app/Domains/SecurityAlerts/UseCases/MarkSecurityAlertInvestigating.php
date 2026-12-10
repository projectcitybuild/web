<?php

namespace App\Domains\SecurityAlerts\UseCases;

use App\Domains\SecurityAlerts\Data\SecurityAlertStatus;
use App\Domains\SecurityAlerts\Services\SecurityAlertActivityRecorder;
use App\Models\Account;
use App\Models\SecurityAlert;
use Illuminate\Validation\ValidationException;

final class MarkSecurityAlertInvestigating
{
    public function __construct(
        private SecurityAlertActivityRecorder $activityRecorder,
    ) {}

    /**
     * @throws ValidationException if the alert is closed and must be reopened first
     */
    public function execute(SecurityAlert $securityAlert, Account $account): void
    {
        $this->activityRecorder->record($securityAlert, $account, 'investigating', function (SecurityAlert $alert): ?array {
            if ($alert->status === SecurityAlertStatus::CLOSED) {
                throw ValidationException::withMessages([
                    'status' => 'Reopen this alert before investigating it.',
                ]);
            }

            if ($alert->status === SecurityAlertStatus::INVESTIGATING) {
                return null;
            }

            $alert->status = SecurityAlertStatus::INVESTIGATING;

            return ['status' => SecurityAlertStatus::INVESTIGATING->value];
        });
    }
}
