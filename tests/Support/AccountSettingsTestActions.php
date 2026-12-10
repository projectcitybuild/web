<?php

namespace Tests\Support;

use App\Http\Routes\RoutesWebFront;
use App\Models\Account;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** @mixin TestCase */
trait AccountSettingsTestActions
{
    protected function submitEmailChange(Account $account, string $newEmail): TestResponse
    {
        return $this->actingAs($account)->post(
            uri: route(RoutesWebFront::FRONT_ACCOUNT_SETTINGS_EMAIL),
            data: ['email' => $newEmail],
        );
    }

    protected function submitPasswordChange(
        Account $account,
        string $oldPassword,
        string $newPassword,
        string $newPasswordConfirmation,
    ): TestResponse {
        return $this->actingAs($account)->post(route(RoutesWebFront::FRONT_ACCOUNT_SETTINGS_PASSWORD), [
            'old_password' => $oldPassword,
            'new_password' => $newPassword,
            'new_password_confirm' => $newPasswordConfirmation,
        ]);
    }

    protected function submitUsernameChange(Account $account, string $newUsername): TestResponse
    {
        return $this->actingAs($account)->post(route(RoutesWebFront::FRONT_ACCOUNT_SETTINGS_USERNAME), [
            'username' => $newUsername,
        ]);
    }
}
