<?php

namespace App\Domains\PlayerReports\Queries;

use App\Domains\PlayerReports\Data\PlayerReportVisibility;
use App\Models\Account;
use App\Models\PlayerReport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

final class AssignablePlayerReportAccountsQuery
{
    /**
     * @return Builder<Account>
     */
    public function forReport(PlayerReport $playerReport): Builder
    {
        return Account::query()->whereHas(
            'roles',
            function (Builder $query) use ($playerReport): void {
                if ($playerReport->visibility === PlayerReportVisibility::ADMINISTRATORS) {
                    $query->where('is_admin', true);

                    return;
                }

                $query->where(fn (Builder $query) => $query
                    ->where('role_type', 'staff')
                    ->orWhere('is_admin', true));
            },
        );
    }

    /**
     * @return Collection<int, array{id: int, name: string, alias: string, uuid: string}>
     */
    public function search(PlayerReport $playerReport, string $search): Collection
    {
        $aliasSearch = '%'.$search.'%';

        return $this->forReport($playerReport)
            ->whereNotIn('accounts.id', $playerReport->assignees()->select('accounts.id'))
            ->whereHas(
                'minecraftAccount',
                fn (Builder $query) => $query->where('alias', 'like', $aliasSearch),
            )
            ->with([
                'minecraftAccount' => fn (HasMany $query) => $query
                    ->where('alias', 'like', $aliasSearch)
                    ->orderBy('id'),
            ])
            ->orderBy('username')
            ->limit(10)
            ->get(['accounts.id', 'accounts.username'])
            ->map(function (Account $account): array {
                $player = $account->minecraftAccount->first();

                return [
                    'id' => $account->id,
                    'name' => $account->username,
                    'alias' => $player->alias,
                    'uuid' => $player->uuid,
                ];
            })
            ->values();
    }
}
