<?php

namespace App\Domains\Commands\Services;

use App\Models\CommandExecution;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class CommandExecutionAnalyticsService
{
    public function totalExecutionsByCommand(): Collection
    {
        return CommandExecution::query()
            ->selectRaw('command_root, COUNT(*) AS execution_count')
            ->groupBy('command_root')
            ->orderBy('command_root')
            ->toBase()
            ->get();
    }

    public function distinctPlayersByCommand(): Collection
    {
        return CommandExecution::query()
            ->selectRaw('command_root, COUNT(DISTINCT player_uuid) AS distinct_player_count')
            ->groupBy('command_root')
            ->orderBy('command_root')
            ->toBase()
            ->get();
    }

    public function totalExecutionsByCommandOverTime(
        CarbonInterface $from,
        CarbonInterface $to,
    ): Collection {
        return CommandExecution::query()
            ->selectRaw('DATE(created_at) AS execution_date, command_root, COUNT(*) AS execution_count')
            ->whereBetween('created_at', [$from, $to])
            ->groupByRaw('DATE(created_at), command_root')
            ->orderByRaw('DATE(created_at), command_root')
            ->toBase()
            ->get();
    }

    public function mostFrequentlyUsedCommands(int $limit = 10): Collection
    {
        return CommandExecution::query()
            ->selectRaw('command_root, COUNT(*) AS execution_count')
            ->groupBy('command_root')
            ->orderByDesc('execution_count')
            ->orderBy('command_root')
            ->limit($limit)
            ->toBase()
            ->get();
    }

    public function commandsExecutedWhileOp(): int
    {
        return CommandExecution::query()->where('was_op', true)->count();
    }

    public function commandsExecutedDuringElevations(): int
    {
        return CommandExecution::duringElevation()->count();
    }

    public function commandsExecutedOutsideElevations(): int
    {
        return CommandExecution::outsideElevation()->count();
    }
}
