<?php

namespace App\Domains\SecurityAlerts\UseCases;

use App\Domains\SecurityAlerts\Services\SecurityAlertActivityRecorder;
use App\Models\Account;
use App\Models\SecurityAlert;

final class UnassignSecurityAlert
{
    public function __construct(
        private SecurityAlertActivityRecorder $activityRecorder,
    ) {}

    public function execute(SecurityAlert $securityAlert, Account $account): void
    {
        $this->activityRecorder->record($securityAlert, $account, 'unassigned', function (SecurityAlert $alert): ?array {
            if ($alert->assigned_to === null) {
                return null;
            }

            $previousAssignee = $alert->assigned_to;
            $alert->assigned_to = null;

            return ['previous_assignee_id' => $previousAssignee];
        });
    }
}
