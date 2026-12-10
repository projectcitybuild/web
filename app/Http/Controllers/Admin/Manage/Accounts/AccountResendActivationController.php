<?php

namespace App\Http\Controllers\Admin\Manage\Accounts;

use App\Domains\Activation\UseCases\SendActivationEmail;
use App\Domains\Permissions\AuthorizesPermissions;
use App\Domains\Permissions\WebManagePermission;
use App\Http\Routes\RoutesWebAdmin;
use App\Models\Account;

class AccountResendActivationController
{
    use AuthorizesPermissions;

    public function __invoke(Account $account, SendActivationEmail $sendActivationEmail)
    {
        $this->requires(WebManagePermission::ACCOUNTS_EDIT);

        $sendActivationEmail->execute($account);

        return to_route(RoutesWebAdmin::MANAGE_ACCOUNTS_SHOW, $account)
            ->with(['success' => 'Activation email sent to '.$account->email]);
    }
}
