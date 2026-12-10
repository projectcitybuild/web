<?php

namespace App\Domains\SecurityAlerts\UseCases;

use App\Domains\SecurityAlerts\Services\SecurityAlertActivityRecorder;
use App\Models\Account;
use App\Models\SecurityAlert;

final class AssignSecurityAlertToAccount
{
    public function __construct(
        private SecurityAlertActivityRecorder $activityRecorder,
    ) {}

    public function execute(SecurityAlert $securityAlert, Account $account): void
    {
        $this->activityRecorder->record($securityAlert, $account, 'assigned', function (SecurityAlert $alert) use ($account): ?array {
            if ($alert->assigned_to === $account->id) {
                return null;
            }

            $alert->assigned_to = $account->id;

            return ['assigned_to' => $account->id];
        });
    }
}
