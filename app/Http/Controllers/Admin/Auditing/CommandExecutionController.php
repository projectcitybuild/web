<?php

namespace App\Http\Controllers\Admin\Auditing;

use App\Domains\Commands\Data\CommandActorType;
use App\Domains\Commands\Data\CommandExecutionOutcome;
use App\Http\Controllers\Admin\RendersAdminApp;
use App\Http\Controllers\Admin\SortsAdminLists;
use App\Http\Controllers\WebController;
use App\Http\Data\AdminCommandExecutionData;
use App\Models\CommandExecution;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Response;

final class CommandExecutionController extends WebController
{
    use RendersAdminApp;
    use SortsAdminLists;

    public function index(Request $request): Response
    {
        if (! $request->user()->isAdmin()) {
            abort(403);
        }

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'actor_type' => ['nullable', 'string', Rule::in(array_map(
                fn (CommandActorType $actorType): string => $actorType->value,
                CommandActorType::cases(),
            ))],
            'outcome' => ['nullable', 'string', Rule::in(array_map(
                fn (CommandExecutionOutcome $outcome): string => $outcome->value,
                CommandExecutionOutcome::cases(),
            ))],
        ]);
        $sortableColumns = [
            'commandRoot' => 'command_root',
            'commandInput' => 'command_input',
            'actorType' => 'actor_type',
            'wasOp' => 'was_op',
            'outcome' => 'outcome',
            'createdAt' => 'created_at',
        ];
        $sortState = $this->adminListSortState($request, $sortableColumns);

        $query = CommandExecution::query()
            ->with('player:id,uuid,alias')
            ->when($filters['search'] ?? null, fn ($query, string $search) => $query->where(
                fn ($query) => $query
                    ->where('command_root', 'like', '%'.$search.'%')
                    ->orWhere('command_input', 'like', '%'.$search.'%')
                    ->orWhere('player_uuid', 'like', '%'.$search.'%')
                    ->orWhereHas('player', fn ($query) => $query->where('alias', 'like', '%'.$search.'%'))
            ))
            ->when($filters['actor_type'] ?? null, fn ($query, string $actorType) => $query->where('actor_type', $actorType))
            ->when($filters['outcome'] ?? null, fn ($query, string $outcome) => $query->where('outcome', $outcome));

        $this->applyAdminListSort($query, $sortableColumns, $sortState, 'created_at');

        $executions = $query->paginate(50)
            ->withQueryString()
            ->through(fn (CommandExecution $execution): array => [
                ...AdminCommandExecutionData::fromModel($execution)->toArray(),
                'player' => $execution->player?->alias ?? $execution->player_uuid,
            ]);

        return $this->inertiaRender('CommandExecutions/CommandExecutionList', [
            'executions' => $executions,
            'filters' => [
                'search' => $filters['search'] ?? '',
                'actor_type' => $filters['actor_type'] ?? '',
                'outcome' => $filters['outcome'] ?? '',
            ],
            'indexUrl' => route('auditing.command-executions.index'),
            ...$sortState,
        ]);
    }
}
