<?php

namespace App\Domains\PlayerReports\Queries;

use App\Domains\PlayerReports\Data\PlayerReportStatus;
use App\Domains\PlayerReports\Data\PlayerReportVisibility;
use App\Models\Account;
use App\Models\PlayerReport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

final class PlayerReportListQuery
{
    public function paginate(Account $viewer, ?PlayerReportStatus $status): LengthAwarePaginator
    {
        return PlayerReport::query()
            ->when(! $viewer->isAdmin(), fn (Builder $query) => $query->where('visibility', PlayerReportVisibility::STANDARD->value))
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status->value))
            ->with(['reporterAccount', 'assignees.minecraftAccount', 'attachments'])
            ->orderByRaw('FIELD(status, ?) DESC', [PlayerReportStatus::OPEN->value])
            ->orderByDesc('id')
            ->paginate(30);
    }
}
