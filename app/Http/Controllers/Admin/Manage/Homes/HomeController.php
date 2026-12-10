<?php

namespace App\Http\Controllers\Admin\Manage\Homes;

use App\Core\Domains\MinecraftCoordinate\MinecraftCoordinate;
use App\Core\Domains\MinecraftCoordinate\ValidatesCoordinates;
use App\Core\Domains\MinecraftUUID\Data\MinecraftUUID;
use App\Core\Domains\MinecraftUUID\Rules\MinecraftUUIDRule;
use App\Domains\Homes\Exceptions\HomeLimitReachedException;
use App\Domains\Homes\Services\HomeService;
use App\Domains\Permissions\AuthorizesPermissions;
use App\Domains\Permissions\WebManagePermission;
use App\Http\Controllers\Admin\RendersAdminApp;
use App\Http\Controllers\Admin\SortsAdminLists;
use App\Http\Controllers\WebController;
use App\Http\Data\MinecraftHomeData;
use App\Http\Routes\RoutesWebAdmin;
use App\Models\MinecraftHome;
use App\Models\MinecraftPlayer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class HomeController extends WebController
{
    use AuthorizesPermissions;
    use RendersAdminApp;
    use SortsAdminLists;
    use ValidatesCoordinates;

    public function __construct(
        private readonly HomeService $homeService,
    ) {}

    public function index(Request $request)
    {
        $this->requires(WebManagePermission::HOMES_VIEW);

        $sortableColumns = [
            'id' => 'id',
            'name' => 'name',
            'world' => 'world',
            'x' => 'x',
            'y' => 'y',
            'z' => 'z',
            'pitch' => 'pitch',
            'yaw' => 'yaw',
            'created_at' => 'created_at',
            'updated_at' => 'updated_at',
        ];
        $sortState = $this->adminListSortState($request, $sortableColumns);

        $homes = function () use ($sortableColumns, $sortState) {
            $query = MinecraftHome::with('player');
            $this->applyAdminListSort($query, $sortableColumns, $sortState, 'created_at');

            return $query->paginate(50)->withQueryString();
        };

        if (request()->wantsJson()) {
            return $homes();
        }
        return $this->inertiaRender('Homes/HomeList', [
            'homes' => Inertia::defer(fn () => $homes()->through(
                fn (MinecraftHome $home): array => MinecraftHomeData::fromModel($home)->toArray(),
            )),
            ...$sortState,
        ]);
    }

    public function create(Request $request)
    {
        $this->requires(WebManagePermission::HOMES_EDIT);

        return $this->inertiaRender('Homes/HomeCreate');
    }

    public function store(Request $request): RedirectResponse
    {
        $this->requires(WebManagePermission::HOMES_EDIT);

        $validated = $request->validate([
            'name' => ['required', 'string', 'alpha_dash', Rule::unique(MinecraftHome::tableName())],
            'player_uuid' => ['required', new MinecraftUUIDRule],
            'player_alias' => ['required'],
            ...$this->coordinateRules,
        ]);

        $player = MinecraftPlayer::firstOrCreate(
            uuid: new MinecraftUUID($validated['player_uuid']),
            alias: $validated['player_alias'],
        );

        try {
            $this->homeService->create(
                player: $player,
                coordinate: MinecraftCoordinate::fromValidatedRequest($validated),
                name: $validated['name'],
            );
        } catch (HomeLimitReachedException $e) {
            throw ValidationException::withMessages([
                'error' => [$e->getMessage()],
            ]);
        }

        return to_route(RoutesWebAdmin::MANAGE_HOMES_INDEX)
            ->with(['success' => 'Home created successfully.']);
    }

    public function edit(MinecraftHome $home)
    {
        $this->requires(WebManagePermission::HOMES_EDIT);

        $home->load('player');

        return $this->inertiaRender('Homes/HomeEdit', [
            'home' => MinecraftHomeData::fromModel($home),
        ]);
    }

    public function update(Request $request, MinecraftHome $home)
    {
        $this->requires(WebManagePermission::HOMES_EDIT);

        $validated = $request->validate([
            'name' => ['required', 'string', 'alpha_dash', Rule::unique(MinecraftHome::tableName())->ignore($home)],
            'player_uuid' => ['required', new MinecraftUUIDRule],
            'player_alias' => ['required'],
            ...$this->coordinateRules,
        ]);

        $player = MinecraftPlayer::firstOrCreate(
            uuid: new MinecraftUUID($validated['player_uuid']),
            alias: $validated['player_alias'],
        );

        try {
            $this->homeService->update(
                home: $home,
                player: $player,
                coordinate: MinecraftCoordinate::fromValidatedRequest($validated),
                name: $validated['name'],
            );
        } catch (HomeLimitReachedException $e) {
            throw ValidationException::withMessages([
                'error' => [$e->getMessage()],
            ]);
        }

        return to_route(RoutesWebAdmin::MANAGE_HOMES_INDEX)
            ->with(['success' => 'Home updated successfully.']);
    }

    public function destroy(Request $request, MinecraftHome $home)
    {
        $this->requires(WebManagePermission::HOMES_EDIT);

        $home->delete();

        return to_route(RoutesWebAdmin::MANAGE_HOMES_INDEX)
            ->with(['success' => 'Home '.$home->name.' deleted successfully.']);
    }
}
