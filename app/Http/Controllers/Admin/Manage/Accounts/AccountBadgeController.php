<?php

namespace App\Http\Controllers\Admin\Manage\Accounts;

use App\Domains\MinecraftEventBus\Events\MinecraftPlayerUpdated;
use App\Domains\Permissions\AuthorizesPermissions;
use App\Domains\Permissions\WebManagePermission;
use App\Http\Controllers\Admin\RendersAdminApp;
use App\Http\Data\AdminAccountBadgeData;
use App\Http\Routes\RoutesWebAdmin;
use App\Models\Account;
use App\Models\Badge;
use Illuminate\Http\Request;

class AccountBadgeController
{
    use AuthorizesPermissions;
    use RendersAdminApp;

    public function index(Request $request, Account $account)
    {
        $this->requires(WebManagePermission::ACCOUNTS_VIEW);

        $badges = Badge::get();
        $accountBadgeIds = $account->badges->pluck(Badge::primaryKey());

        return $this->inertiaRender('Accounts/AccountBadgeSelect', [
            'badges' => $badges->map(AdminAccountBadgeData::fromModel(...))->all(),
            'account_badge_ids' => $accountBadgeIds ?? [],
            'account_id' => $account->id,
        ]);
    }

    public function update(Request $request, Account $account)
    {
        $this->requires(WebManagePermission::ACCOUNTS_EDIT);

        $request->validate([
            'account_badge_ids' => [],
        ]);

        $account->badges()->sync(
            $request->input('account_badge_ids', []),
        );
        $account->minecraftAccount()->each(function ($player) {
            MinecraftPlayerUpdated::dispatch($player);
        });

        return to_route(RoutesWebAdmin::MANAGE_ACCOUNTS_SHOW, $account)
            ->with(['success' => 'Badges updated successfully.']);
    }
}
