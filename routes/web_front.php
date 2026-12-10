<?php

use App\Http\Controllers\Front\Account\AccountBillingController;
use App\Http\Controllers\Front\Account\AccountDonationController;
use App\Http\Controllers\Front\Account\AccountGameAccountController;
use App\Http\Controllers\Front\Account\AccountProfileController;
use App\Http\Controllers\Front\Account\AccountRecordsController;
use App\Http\Controllers\Front\Account\Settings\DiscordAccountController;
use App\Http\Controllers\Front\Account\Settings\MfaDisableController;
use App\Http\Controllers\Front\Account\Settings\MfaFinishController;
use App\Http\Controllers\Front\Account\Settings\MfaResetBackupController;
use App\Http\Controllers\Front\Account\Settings\MfaSetupController;
use App\Http\Controllers\Front\Account\Settings\MfaStartController;
use App\Http\Controllers\Front\Account\Settings\MfaStatusController;
use App\Http\Controllers\Front\Account\Settings\UpdateEmailController;
use App\Http\Controllers\Front\Account\Settings\UpdatePasswordController;
use App\Http\Controllers\Front\Account\Settings\UpdateUsernameController;
use App\Http\Controllers\Front\Auth\ActivateAccountController;
use App\Http\Controllers\Front\Auth\LoginController;
use App\Http\Controllers\Front\Auth\LogoutController;
use App\Http\Controllers\Front\Auth\Mfa\MfaLoginGateController;
use App\Http\Controllers\Front\Auth\Mfa\MfaRecoveryController;
use App\Http\Controllers\Front\Auth\OidcReauthenticationController;
use App\Http\Controllers\Front\Auth\PasswordResetController;
use App\Http\Controllers\Front\Auth\ReauthController;
use App\Http\Controllers\Front\Auth\RegisterController;
use App\Http\Controllers\Front\BanAppeal\BanAppealController;
use App\Http\Controllers\Front\BanAppeal\BanAppealFormController;
use App\Http\Controllers\Front\BanAppeal\BanAppealSearchController;
use App\Http\Controllers\Front\BanlistController;
use App\Http\Controllers\Front\BuilderRankApplicationController;
use App\Http\Controllers\Front\ContactController;
use App\Http\Controllers\Front\DonationController;
use App\Http\Controllers\Front\HomeController;
use App\Http\Controllers\Front\InstagramImageController;
use App\Http\Controllers\Front\PlayerReportController;
use App\Http\Controllers\Front\PublicProfileController;
use App\Http\Routes\RoutesWebFront;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)
    ->name(RoutesWebFront::FRONT_HOME);

Route::get('instagram-images/{imageKey}', InstagramImageController::class)
    ->where('imageKey', '[a-f0-9]{64}')
    ->name(RoutesWebFront::FRONT_INSTAGRAM_IMAGE);

Route::view('connect', 'front.pages.connect')
    ->name(RoutesWebFront::FRONT_CONNECT);

Route::get('maps', fn () => view('front.pages.maps'))
    ->name(RoutesWebFront::FRONT_MAPS);

Route::get('profile/{minecraft_uuid}', [PublicProfileController::class, 'show'])
    ->name(RoutesWebFront::FRONT_PROFILE_SHOW);

Route::prefix('player-report')->group(function () {
    Route::get('/', [PlayerReportController::class, 'create'])
        ->name(RoutesWebFront::REPORT);

    Route::post('/', [PlayerReportController::class, 'store'])
        ->name(RoutesWebFront::REPORT_SUBMIT)
        ->middleware('throttle:5,1');
});

Route::prefix('contact')->group(function () {
    Route::get('/', [ContactController::class, 'index'])
        ->name(RoutesWebFront::FRONT_CONTACT);

    Route::post('/', [ContactController::class, 'store'])
        ->name(RoutesWebFront::FRONT_CONTACT_SUBMIT)
        ->middleware('throttle:3,1');
});

Route::prefix('donate')->group(function () {
    Route::get('/', [DonationController::class, 'index'])
        ->name(RoutesWebFront::FRONT_DONATE);

    Route::post('checkout', [DonationController::class, 'checkout'])
        ->name(RoutesWebFront::FRONT_DONATIONS_CHECKOUT);

    Route::get('success', [DonationController::class, 'success'])
        ->name(RoutesWebFront::FRONT_DONATE_SUCCESS);
});

Route::group([
    'prefix' => 'rank-up',
    'middleware' => ['auth', 'activated', 'mfa'],
], function () {
    Route::get('/', [BuilderRankApplicationController::class, 'create'])
        ->name(RoutesWebFront::FRONT_RANK_UP);

    Route::post('/', [BuilderRankApplicationController::class, 'store'])
        ->name(RoutesWebFront::FRONT_RANK_UP_SUBMIT);

    Route::get('{application}', [BuilderRankApplicationController::class, 'show'])
        ->name(RoutesWebFront::FRONT_RANK_UP_STATUS);
});

Route::prefix('appeal')->group(function () {
    Route::view('/', 'front.pages.ban-appeal.index')
        ->name(RoutesWebFront::FRONT_APPEAL);

    Route::get('search', [BanAppealSearchController::class, 'index'])
        ->name(RoutesWebFront::FRONT_APPEAL_SEARCH)
        ->middleware('throttle:15,1');

    Route::prefix('create')->group(function () {
        Route::get('/', [BanAppealFormController::class, 'index'])
            ->name(RoutesWebFront::FRONT_APPEAL_FORM);

        Route::post('/', [BanAppealFormController::class, 'store'])
            ->name(RoutesWebFront::FRONT_APPEAL_FORM_SUBMIT)
            ->middleware('throttle:8,1');

        Route::get('{ban}', [BanAppealFormController::class, 'show'])
            ->name(RoutesWebFront::FRONT_APPEAL_FORM_PREFILLED);
    });

    Route::get('{banAppeal}', [BanAppealController::class, 'show'])
        ->name(RoutesWebFront::FRONT_APPEAL_SHOW);
});

Route::prefix('bans')->group(function () {
    Route::get('/', [BanlistController::class, 'index'])
        ->name(RoutesWebFront::FRONT_BANLIST);

    Route::get('{ban}', [BanlistController::class, 'show'])
        ->name(RoutesWebFront::FRONT_BANS_DETAILS);

    Route::get('{ban}/appeal', [BanAppealFormController::class, 'create'])
        ->name(RoutesWebFront::FRONT_APPEAL_CREATE);

    Route::post('{ban}/appeal', [BanAppealFormController::class, 'store'])
        ->name(RoutesWebFront::FRONT_APPEAL_SUBMIT)
        ->middleware('throttle:8,1');
});

Route::prefix('auth')->group(function () {
    Route::prefix('login')->group(function () {
        Route::get('/', [LoginController::class, 'show'])
            ->name(RoutesWebFront::FRONT_LOGIN)
            ->middleware(['guest']);

        Route::post('/', [LoginController::class, 'login'])
            ->name(RoutesWebFront::FRONT_LOGIN_SUBMIT)
            ->middleware(['guest', 'throttle:login'])
            ->block();
    });

    Route::prefix('oidc/reauth')->group(function () {
        Route::get('/', [OidcReauthenticationController::class, 'show'])
            ->name(RoutesWebFront::FRONT_OIDC_REAUTH)
            ->block();

        Route::post('/', [OidcReauthenticationController::class, 'store'])
            ->name(RoutesWebFront::FRONT_OIDC_REAUTH_SUBMIT)
            ->middleware('throttle:6,1')
            ->block();
    });

    Route::get('logout', LogoutController::class)
        ->name(RoutesWebFront::FRONT_LOGOUT)
        ->middleware(['auth'])
        ->block();

    Route::prefix('confirm')->group(function () {
        Route::get('/', [ReauthController::class, 'show'])
            ->name(RoutesWebFront::FRONT_PASSWORD_CONFIRM)
            ->middleware(['auth']);

        Route::post('/', [ReauthController::class, 'store'])
            ->name(RoutesWebFront::FRONT_PASSWORD_CONFIRM_SUBMIT)
            ->middleware(['auth', 'throttle:6,1']);
    });

    Route::prefix('mfa')->group(function () {
        Route::get('/', [MfaLoginGateController::class, 'show'])
            ->name(RoutesWebFront::FRONT_LOGIN_MFA)
            ->middleware(['auth', 'activated', 'active-mfa']);

        Route::post('/', [MfaLoginGateController::class, 'store'])
            ->name(RoutesWebFront::FRONT_LOGIN_MFA_SUBMIT)
            ->middleware(['auth', 'activated', 'active-mfa', 'throttle:6,1'])
            ->block();

        Route::get('recover', [MfaRecoveryController::class, 'show'])
            ->name(RoutesWebFront::FRONT_LOGIN_MFA_RECOVER)
            ->middleware(['auth', 'activated', 'active-mfa']);

        Route::delete('recover', [MfaRecoveryController::class, 'destroy'])
            ->name(RoutesWebFront::FRONT_LOGIN_MFA_RECOVER_SUBMIT)
            ->middleware(['auth', 'activated', 'active-mfa', 'throttle:6,1']);
    });

    Route::prefix('password-reset')->group(function () {
        Route::get('/', [PasswordResetController::class, 'create'])
            ->name(RoutesWebFront::FRONT_PASSWORD_RESET_CREATE)
            ->middleware(['guest']);

        Route::post('/', [PasswordResetController::class, 'store'])
            ->name(RoutesWebFront::FRONT_PASSWORD_RESET_STORE)
            ->middleware(['guest']);

        Route::get('edit', [PasswordResetController::class, 'edit'])
            ->name(RoutesWebFront::FRONT_PASSWORD_RESET_EDIT)
            ->middleware(['signed', 'guest']);

        Route::patch('edit', [PasswordResetController::class, 'update'])
            ->name(RoutesWebFront::FRONT_PASSWORD_RESET_UPDATE)
            ->middleware(['guest']);
    });

    Route::prefix('register')->group(function () {
        Route::get('/', [RegisterController::class, 'show'])
            ->name(RoutesWebFront::FRONT_REGISTER)
            ->middleware(['guest']);

        Route::post('/', [RegisterController::class, 'store'])
            ->name(RoutesWebFront::FRONT_REGISTER_SUBMIT)
            ->middleware(['guest']);
    });

    Route::prefix('activate')->group(function () {
        Route::get('/', [ActivateAccountController::class, 'show'])
            ->name(RoutesWebFront::FRONT_ACTIVATE)
            ->middleware(['auth', 'not-activated']);

        Route::get('verify/{token}', [ActivateAccountController::class, 'activate'])
            ->name(RoutesWebFront::FRONT_ACTIVATE_VERIFY)
            ->middleware(['auth', 'not-activated', 'signed']);

        Route::post('resend', [ActivateAccountController::class, 'resendMail'])
            ->name(RoutesWebFront::FRONT_ACTIVATE_RESEND)
            ->middleware(['auth', 'not-activated', 'throttle:3,1']);
    });
});

Route::group([
    'prefix' => 'account',
    'middleware' => ['auth', 'activated', 'mfa'],
], function () {
    Route::redirect(uri: 'settings', destination: 'settings/email')
        ->name(RoutesWebFront::FRONT_ACCOUNT_SETTINGS);

    Route::get('/', [AccountProfileController::class, 'show'])
        ->name(RoutesWebFront::FRONT_ACCOUNT_PROFILE);

    Route::get('donations', [AccountDonationController::class, 'index'])
        ->name(RoutesWebFront::FRONT_ACCOUNT_DONATIONS);

    Route::get('records', [AccountRecordsController::class, 'index'])
        ->name(RoutesWebFront::FRONT_ACCOUNT_RECORDS);

    Route::prefix('games')->group(function () {
        Route::get('/', [AccountGameAccountController::class, 'index'])
            ->name(RoutesWebFront::FRONT_ACCOUNT_GAMES);

        Route::delete('/{minecraft_player}', [AccountGameAccountController::class, 'destroy'])
            ->name(RoutesWebFront::FRONT_ACCOUNT_GAMES_DELETE);
    });

    Route::prefix('settings')->group(function () {
        Route::prefix('discord')->group(function () {
            Route::get('/', [DiscordAccountController::class, 'show'])
                ->name(RoutesWebFront::FRONT_ACCOUNT_SETTINGS_DISCORD);

            Route::get('connect', [DiscordAccountController::class, 'connect'])
                ->name(RoutesWebFront::FRONT_ACCOUNT_SETTINGS_DISCORD_CONNECT);

            Route::get('callback', [DiscordAccountController::class, 'callback'])
                ->name(RoutesWebFront::FRONT_ACCOUNT_SETTINGS_DISCORD_CALLBACK);

            Route::delete('/', [DiscordAccountController::class, 'unlink'])
                ->name(RoutesWebFront::FRONT_ACCOUNT_SETTINGS_DISCORD_UNLINK);

            Route::post('sync', [DiscordAccountController::class, 'sync'])
                ->name(RoutesWebFront::FRONT_ACCOUNT_SETTINGS_DISCORD_SYNC);
        });

        Route::prefix('username')->group(function () {
            Route::get('/', [UpdateUsernameController::class, 'show'])
                ->name(RoutesWebFront::FRONT_ACCOUNT_SETTINGS_USERNAME);

            Route::post('/', [UpdateUsernameController::class, 'store'])
                ->name(RoutesWebFront::FRONT_ACCOUNT_SETTINGS_USERNAME_STORE);
        });

        Route::prefix('password')->group(function () {
            Route::get('/', [UpdatePasswordController::class, 'show'])
                ->name(RoutesWebFront::FRONT_ACCOUNT_SETTINGS_PASSWORD);

            Route::post('/', [UpdatePasswordController::class, 'store'])
                ->name(RoutesWebFront::FRONT_ACCOUNT_SETTINGS_PASSWORD_STORE);
        });

        Route::prefix('email')->group(function () {
            Route::get('/', [UpdateEmailController::class, 'show'])
                ->name(RoutesWebFront::FRONT_ACCOUNT_SETTINGS_EMAIL);

            Route::post('/', [UpdateEmailController::class, 'store'])
                ->name(RoutesWebFront::FRONT_ACCOUNT_SETTINGS_EMAIL_VERIFY);

            Route::get('update', [UpdateEmailController::class, 'update'])
                ->name(RoutesWebFront::FRONT_ACCOUNT_SETTINGS_EMAIL_UPDATE)
                ->middleware('signed');
        });

        Route::prefix('mfa')->group(function () {
            Route::get('/', [MfaStatusController::class, 'show'])
                ->name(RoutesWebFront::FRONT_ACCOUNT_SETTINGS_MFA);

            Route::post('/', MfaStartController::class)
                ->name(RoutesWebFront::FRONT_ACCOUNT_SETTINGS_MFA_START);

            Route::get('setup', MfaSetupController::class)
                ->name(RoutesWebFront::FRONT_ACCOUNT_SETTINGS_MFA_SETUP);

            Route::post('finish', MfaFinishController::class)
                ->name(RoutesWebFront::FRONT_ACCOUNT_SETTINGS_MFA_FINISH);

            Route::get('disable', [MfaDisableController::class, 'show'])
                ->name(RoutesWebFront::FRONT_ACCOUNT_SETTINGS_MFA_DISABLE)
                ->middleware('password.confirm');

            Route::delete('disable', [MfaDisableController::class, 'destroy'])
                ->name(RoutesWebFront::FRONT_ACCOUNT_SETTINGS_MFA_DISABLE_CONFIRM)
                ->middleware('password.confirm');

            Route::get('backup', [MfaResetBackupController::class, 'show'])
                ->name(RoutesWebFront::FRONT_ACCOUNT_SETTINGS_MFA_RESET_BACKUP)
                ->middleware('password.confirm');

            Route::post('backup', [MfaResetBackupController::class, 'update'])
                ->name(RoutesWebFront::FRONT_ACCOUNT_SETTINGS_MFA_RESET_BACKUP_CONFIRM)
                ->middleware('password.confirm');
        });

        Route::get('billing', [AccountBillingController::class, 'index'])
            ->name(RoutesWebFront::FRONT_ACCOUNT_SETTINGS_BILLING);
    });
});
