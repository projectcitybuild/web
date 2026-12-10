<?php

namespace App\Domains\PlayerReports\UseCases;

use App\Models\Account;
use App\Models\PlayerReport;

final class AssignPlayerReportAssignees
{
    /**
     * @param  list<int>  $accountIds  Staff account IDs that should be the only assignees
     */
    public function execute(PlayerReport $playerReport, array $accountIds, Account $assignedBy): void
    {
        $playerReport->assignees()->syncWithPivotValues(
            array_unique($accountIds),
            ['assigned_by_account_id' => $assignedBy->getAuthIdentifier()],
        );
    }
}
