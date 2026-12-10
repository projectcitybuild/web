<?php

namespace App\Http\Controllers\Admin\Manage\Accounts;

use App\Core\Domains\MinecraftUUID\Data\MinecraftUUID;
use App\Core\Domains\MinecraftUUID\Rules\MinecraftUUIDRule;
use App\Domains\Permissions\AuthorizesPermissions;
use App\Domains\Permissions\WebManagePermission;
use App\Http\Controllers\Admin\RendersAdminApp;
use App\Http\Controllers\WebController;
use App\Http\Routes\RoutesWebAdmin;
use App\Models\Account;
use App\Models\MinecraftPlayer;
use Illuminate\Http\Request;

class AccountPlayerController extends WebController
{
    use AuthorizesPermissions;
    use RendersAdminApp;

    public function create(Request $request, Account $account)
    {
        $this->requires(WebManagePermission::ACCOUNTS_EDIT);

        return $this->inertiaRender('Accounts/AccountPlayerSelect', [
            'account_id' => $account->id,
        ]);
    }

    public function store(Request $request, Account $account)
    {
        $this->requires(WebManagePermission::ACCOUNTS_EDIT);

        $validated = $request->validate([
            'uuid' => ['required', new MinecraftUUIDRule],
            'alias' => ['required', 'string'],
        ]);

        $uuid = MinecraftUUID::tryParse($validated['uuid']);
        $player = MinecraftPlayer::firstOrCreate($uuid, alias: $validated['alias']);

        $player->account()->associate($account);
        $player->save();

        return to_route(RoutesWebAdmin::MANAGE_ACCOUNTS_SHOW, $account)
            ->with(['success' => 'Player linked successfully.']);
    }

    public function destroy(Request $request, Account $account, MinecraftPlayer $player)
    {
        $this->requires(WebManagePermission::ACCOUNTS_EDIT);

        $player->account()->disassociate();
        $player->save();

        return to_route(RoutesWebAdmin::MANAGE_ACCOUNTS_SHOW, $account)
            ->with(['success' => 'Player unlinked successfully.']);
    }
}
