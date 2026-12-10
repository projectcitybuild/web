<?php

namespace App\Http\Controllers\Admin\Manage\Accounts;

use App\Domains\Mfa\Notifications\MfaDisabledNotification;
use App\Domains\Permissions\AuthorizesPermissions;
use App\Domains\Permissions\WebManagePermission;
use App\Http\Controllers\WebController;
use App\Http\Routes\RoutesWebAdmin;
use App\Models\Account;

class AccountMfaController extends WebController
{
    use AuthorizesPermissions;

    public function destroy(Account $account)
    {
        $this->requires(WebManagePermission::ACCOUNTS_EDIT);

        $account->resetTotp();
        $account->save();
        $account->notify(new MfaDisabledNotification);

        return to_route(RoutesWebAdmin::MANAGE_ACCOUNTS_SHOW, $account)
            ->with(['success' => 'Account 2FA deactivated']);
    }
}
