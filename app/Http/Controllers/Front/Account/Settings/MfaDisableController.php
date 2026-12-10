<?php

namespace App\Http\Controllers\Front\Account\Settings;

use App\Domains\Mfa\Notifications\MfaDisabledNotification;
use App\Http\Controllers\WebController;
use App\Http\Routes\RoutesWebFront;
use Illuminate\Http\Request;

class MfaDisableController extends WebController
{
    public function show(Request $request)
    {
        if (! $request->user()->is_totp_enabled) {
            return redirect(route(RoutesWebFront::FRONT_ACCOUNT_SETTINGS_MFA));
        }

        return view('front.pages.account.settings.mfa-disable');
    }

    public function destroy(Request $request)
    {
        $account = $request->user();
        $account->resetTotp();
        $account->save();
        $account->notify(new MfaDisabledNotification);

        return redirect()
            ->route(RoutesWebFront::FRONT_ACCOUNT_SETTINGS_MFA)
            ->with(['success' => '2FA has successfully been removed from your account']);
    }
}
