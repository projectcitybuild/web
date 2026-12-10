<?php

namespace App\Domains\PlayerReports\UseCases;

use App\Domains\PlayerReports\Data\PlayerReportVisibility;
use App\Domains\PlayerReports\Queries\AssignablePlayerReportAccountsQuery;
use App\Models\PlayerReport;
use Illuminate\Support\Facades\DB;

final class ChangePlayerReportVisibility
{
    public function __construct(
        private AssignablePlayerReportAccountsQuery $assignableAccounts,
    ) {}

    /**
     * Changing visibility removes any assignees who are no longer eligible to review the report.
     */
    public function execute(PlayerReport $playerReport, PlayerReportVisibility $visibility): void
    {
        DB::transaction(function () use ($playerReport, $visibility): void {
            $playerReport->forceFill(['visibility' => $visibility])->save();

            $assignableAccountIds = $this->assignableAccounts->forReport($playerReport)->pluck('accounts.id')->all();
            $assignedAccountIds = $playerReport->assignees()->pluck('accounts.id')->all();

            $playerReport->assignees()->detach(array_values(array_diff($assignedAccountIds, $assignableAccountIds)));
        });
    }
}
