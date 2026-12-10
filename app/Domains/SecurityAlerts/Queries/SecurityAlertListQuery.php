<?php

namespace App\Domains\SecurityAlerts\Queries;

use App\Domains\SecurityAlerts\Data\SecurityAlertStatus;
use App\Models\Account;
use App\Models\SecurityAlert;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

final class SecurityAlertListQuery
{
    /**
     * @param  array{status: string, severity: string, type: string, player: string, assigned_to: string}  $filters  Empty strings disable a filter.
     * @return LengthAwarePaginator<int, SecurityAlert>
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        return SecurityAlert::query()
            ->when($filters['status'] !== '', fn (Builder $query) => $query->where('status', $filters['status']))
            ->when($filters['severity'] !== '', fn (Builder $query) => $query->where('severity', $filters['severity']))
            ->when($filters['type'] !== '', fn (Builder $query) => $query->where('type', $filters['type']))
            ->when($filters['player'] !== '', function (Builder $query) use ($filters): void {
                $query->where(function (Builder $query) use ($filters): void {
                    $query->where('player_uuid', $filters['player'])
                        ->orWhere('player_name', 'like', '%'.$filters['player'].'%');
                });
            })
            ->when($filters['assigned_to'] !== '', fn (Builder $query) => $query->where('assigned_to', $filters['assigned_to']))
            ->with('assignee:id,username')
            ->orderByRaw('FIELD(status, ?, ?, ?) ', [
                SecurityAlertStatus::OPEN->value,
                SecurityAlertStatus::INVESTIGATING->value,
                SecurityAlertStatus::CLOSED->value,
            ])
            ->orderByDesc('last_seen_at')
            ->orderByDesc('id')
            ->paginate(30);
    }

    /**
     * @return list<string>
     */
    public function typeOptions(): array
    {
        return SecurityAlert::query()->distinct()->orderBy('type')->pluck('type')->all();
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    public function staffOptions(): array
    {
        return Account::query()
            ->whereHas('roles', fn (Builder $query) => $query
                ->where('role_type', 'staff')
                ->orWhere('is_admin', true))
            ->orderBy('username')
            ->get(['id', 'username'])
            ->map(fn (Account $account): array => [
                'id' => $account->id,
                'name' => $account->username,
            ])
            ->all();
    }
}
