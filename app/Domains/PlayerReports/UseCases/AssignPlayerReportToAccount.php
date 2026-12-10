<?php

namespace App\Domains\PlayerReports\UseCases;

use App\Models\Account;
use App\Models\PlayerReport;

final class AssignPlayerReportToAccount
{
    public function execute(PlayerReport $playerReport, Account $account): void
    {
        $playerReport->assignees()->syncWithoutDetaching([
            $account->getAuthIdentifier() => [
                'assigned_by_account_id' => $account->getAuthIdentifier(),
            ],
        ]);
    }
}
