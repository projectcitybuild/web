<?php

use App\Http\Controllers\Admin\Auditing\ActivityController;
use App\Http\Controllers\Admin\Auditing\BackgroundJobController;
use App\Http\Controllers\Admin\Auditing\CommandExecutionController;
use App\Http\Controllers\Admin\Auditing\ItemContentAudits\ItemContentAuditController;
use App\Http\Controllers\Admin\Auditing\PlayerOpElevationController;
use App\Http\Controllers\Admin\Manage\Accounts\AccountActivateController;
use App\Http\Controllers\Admin\Manage\Accounts\AccountApproveEmailChangeController;
use App\Http\Controllers\Admin\Manage\Accounts\AccountBadgeController;
use App\Http\Controllers\Admin\Manage\Accounts\AccountBanAppealController;
use App\Http\Controllers\Admin\Manage\Accounts\AccountBuilderRankApplicationsController;
use App\Http\Controllers\Admin\Manage\Accounts\AccountController;
use App\Http\Controllers\Admin\Manage\Accounts\AccountDiscordController;
use App\Http\Controllers\Admin\Manage\Accounts\AccountGameAccountController as ManageAccountGameAccountController;
use App\Http\Controllers\Admin\Manage\Accounts\AccountMfaController;
use App\Http\Controllers\Admin\Manage\Accounts\AccountPlayerController;
use App\Http\Controllers\Admin\Manage\Accounts\AccountResendActivationController;
use App\Http\Controllers\Admin\Manage\Accounts\AccountRoleController;
use App\Http\Controllers\Admin\Manage\Badges\BadgeAccountsController;
use App\Http\Controllers\Admin\Manage\Badges\BadgeController;
use App\Http\Controllers\Admin\Manage\Bans\GameIPBanController;
use App\Http\Controllers\Admin\Manage\Bans\GamePlayerBanController;
use App\Http\Controllers\Admin\Manage\DiscordRoleMappingController;
use App\Http\Controllers\Admin\Manage\Donations\DonationController as ManageDonationController;
use App\Http\Controllers\Admin\Manage\Donations\DonationPerkController;
use App\Http\Controllers\Admin\Manage\HomeController as HomeIndexController;
use App\Http\Controllers\Admin\Manage\Homes\HomeController;
use App\Http\Controllers\Admin\Manage\Minecraft\MinecraftConfigController;
use App\Http\Controllers\Admin\Manage\Minecraft\MinecraftWarpController;
use App\Http\Controllers\Admin\Manage\PassportClients\PassportClientController;
use App\Http\Controllers\Admin\Manage\Permissions\PermissionsController;
use App\Http\Controllers\Admin\Manage\PlayerMail\PlayerMailBroadcastController;
use App\Http\Controllers\Admin\Manage\Players\MinecraftPlayerAliasRefreshController;
use App\Http\Controllers\Admin\Manage\Players\MinecraftPlayerAuditController;
use App\Http\Controllers\Admin\Manage\Players\MinecraftPlayerBanController;
use App\Http\Controllers\Admin\Manage\Players\MinecraftPlayerController;
use App\Http\Controllers\Admin\Manage\Players\MinecraftPlayerHomeController;
use App\Http\Controllers\Admin\Manage\Players\MinecraftPlayerIpController;
use App\Http\Controllers\Admin\Manage\Players\MinecraftPlayerSessionController;
use App\Http\Controllers\Admin\Manage\Players\MinecraftPlayerWarningController;
use App\Http\Controllers\Admin\Manage\Roles\RoleAccountController;
use App\Http\Controllers\Admin\Manage\Roles\RoleController;
use App\Http\Controllers\Admin\Manage\Roles\RolePermissionController;
use App\Http\Controllers\Admin\Manage\Servers\ServerController;
use App\Http\Controllers\Admin\Manage\Servers\ServerTokenController;
use App\Http\Controllers\Admin\Manage\Warnings\PlayerWarningController;
use App\Http\Controllers\Admin\Review\BanAppeals\BanAppealController;
use App\Http\Controllers\Admin\Review\BuilderRanks\BuilderRanksController;
use App\Http\Controllers\Admin\Review\HomeController as ReviewHomeController;
use App\Http\Controllers\Admin\Review\PlayerReports\PlayerReportController;
use App\Http\Controllers\Admin\Review\SecurityAlerts\SecurityAlertController;
use App\Http\Routes\RoutesWebAdmin;
use Illuminate\Support\Facades\Route;
use Inertia\EncryptHistoryMiddleware;

Route::prefix('manage')
    ->middleware([
        'auth',
        'activated',
        'mfa',
        'can:access-manage',
        'require-mfa',
        EncryptHistoryMiddleware::class,
    ])
    ->group(function () {
        Route::get('/', HomeIndexController::class)
            ->name(RoutesWebAdmin::MANAGE_INDEX);

        Route::resource('accounts', AccountController::class)
            ->except(['destroy'])
            ->names(RoutesWebAdmin::MANAGE_ACCOUNTS->value);

        Route::prefix('accounts/{account}')->group(function () {
            Route::post('discord/sync', [AccountDiscordController::class, 'sync'])
                ->name(RoutesWebAdmin::MANAGE_ACCOUNTS_DISCORD_SYNC);
            Route::delete('discord', [AccountDiscordController::class, 'destroy'])
                ->name(RoutesWebAdmin::MANAGE_ACCOUNTS_DISCORD_DESTROY);

            Route::post('activate', [AccountActivateController::class, 'update'])
                ->name(RoutesWebAdmin::MANAGE_ACCOUNTS_ACTIVATE_UPDATE);
            Route::delete('activate', [AccountActivateController::class, 'destroy'])
                ->name(RoutesWebAdmin::MANAGE_ACCOUNTS_ACTIVATE_DESTROY);
            Route::post('activate/send', AccountResendActivationController::class)
                ->name(RoutesWebAdmin::MANAGE_ACCOUNTS_ACTIVATE_SEND);

            Route::delete('mfa', [AccountMfaController::class, 'destroy'])
                ->name(RoutesWebAdmin::MANAGE_ACCOUNTS_MFA_DESTROY);

            Route::post('email-change/{accountEmailChange}/approve', AccountApproveEmailChangeController::class)
                ->name(RoutesWebAdmin::MANAGE_ACCOUNTS_EMAIL_CHANGE_APPROVE);
            Route::delete('player/{minecraftPlayer}', [ManageAccountGameAccountController::class, 'delete'])
                ->name(RoutesWebAdmin::MANAGE_ACCOUNTS_PLAYER_DESTROY);

            Route::get('roles', [AccountRoleController::class, 'index'])
                ->name(RoutesWebAdmin::MANAGE_ACCOUNTS_ROLES_INDEX);
            Route::put('roles', [AccountRoleController::class, 'update'])
                ->name(RoutesWebAdmin::MANAGE_ACCOUNTS_ROLES_UPDATE);

            Route::get('badges', [AccountBadgeController::class, 'index'])
                ->name(RoutesWebAdmin::MANAGE_ACCOUNTS_BADGES_INDEX);
            Route::put('badges', [AccountBadgeController::class, 'update'])
                ->name(RoutesWebAdmin::MANAGE_ACCOUNTS_BADGES_UPDATE);

            Route::get('players', [AccountPlayerController::class, 'create'])
                ->name(RoutesWebAdmin::MANAGE_ACCOUNTS_PLAYERS_CREATE);
            Route::post('players', [AccountPlayerController::class, 'store'])
                ->name(RoutesWebAdmin::MANAGE_ACCOUNTS_PLAYERS_STORE);
            Route::delete('players/{player}', [AccountPlayerController::class, 'destroy'])
                ->name(RoutesWebAdmin::MANAGE_ACCOUNTS_PLAYERS_DESTROY);

            Route::get('ban-appeals', [AccountBanAppealController::class, 'index'])
                ->name(RoutesWebAdmin::MANAGE_ACCOUNTS_BAN_APPEALS_INDEX);

            Route::get('builder-ranks', [AccountBuilderRankApplicationsController::class, 'index'])
                ->name(RoutesWebAdmin::MANAGE_ACCOUNTS_BUILDER_RANKS_INDEX);
        });

        Route::resource('players', MinecraftPlayerController::class)
            ->except(['destroy'])
            ->names(RoutesWebAdmin::MANAGE_PLAYERS->value);

        Route::prefix('players/{player}')->group(function () {
            Route::patch('connection-flagged', [MinecraftPlayerController::class, 'updateConnectionFlag'])
                ->name(RoutesWebAdmin::MANAGE_PLAYERS_CONNECTION_FLAGGED_UPDATE);
            Route::get('bans', [MinecraftPlayerBanController::class, 'index'])
                ->name(RoutesWebAdmin::MANAGE_PLAYERS_BANS_INDEX);
            Route::get('warnings', [MinecraftPlayerWarningController::class, 'index'])
                ->name(RoutesWebAdmin::MANAGE_PLAYERS_WARNINGS_INDEX);
            Route::get('ips', [MinecraftPlayerIpController::class, 'index'])
                ->name(RoutesWebAdmin::MANAGE_PLAYERS_IPS_INDEX);
            Route::get('homes', [MinecraftPlayerHomeController::class, 'index'])
                ->name(RoutesWebAdmin::MANAGE_PLAYERS_HOMES_INDEX);
            Route::get('sessions', [MinecraftPlayerSessionController::class, 'index'])
                ->name(RoutesWebAdmin::MANAGE_PLAYERS_SESSIONS_INDEX);
            Route::get('audits', [MinecraftPlayerAuditController::class, 'index'])
                ->name(RoutesWebAdmin::MANAGE_PLAYERS_AUDITS_INDEX);
            Route::post('alias/refresh', MinecraftPlayerAliasRefreshController::class)
                ->name(RoutesWebAdmin::MANAGE_PLAYERS_ALIAS_REFRESH);
        });

        Route::prefix('minecraft')->group(function () {
            Route::get('config', [MinecraftConfigController::class, 'create'])
                ->name(RoutesWebAdmin::MANAGE_MINECRAFT_CONFIG_CREATE);

            Route::post('config', [MinecraftConfigController::class, 'store'])
                ->name(RoutesWebAdmin::MANAGE_MINECRAFT_CONFIG_STORE);

            Route::resource('warps', MinecraftWarpController::class)
                ->names(RoutesWebAdmin::MANAGE_MINECRAFT_WARPS->value);
        });

        Route::get('roles', [RoleController::class, 'index'])->name(RoutesWebAdmin::MANAGE_ROLES_INDEX);
        Route::get('roles/create', [RoleController::class, 'create'])
            ->name(RoutesWebAdmin::MANAGE_ROLES_CREATE);
        Route::post('roles', [RoleController::class, 'store'])
            ->name(RoutesWebAdmin::MANAGE_ROLES_STORE);
        Route::get('roles/{role}/edit', [RoleController::class, 'edit'])
            ->name(RoutesWebAdmin::MANAGE_ROLES_EDIT);
        Route::put('roles/{role}', [RoleController::class, 'update'])
            ->name(RoutesWebAdmin::MANAGE_ROLES_UPDATE);
        Route::delete('roles/{role}', [RoleController::class, 'destroy'])
            ->name(RoutesWebAdmin::MANAGE_ROLES_DESTROY);
        Route::get('roles/{role}/accounts', [RoleAccountController::class, 'index'])
            ->name(RoutesWebAdmin::MANAGE_ROLES_ACCOUNTS_INDEX);
        Route::get('roles/{role}/permissions', [RolePermissionController::class, 'index'])
            ->name(RoutesWebAdmin::MANAGE_ROLES_PERMISSIONS_INDEX);
        Route::put('roles/{role}/permissions', [RolePermissionController::class, 'update'])
            ->name(RoutesWebAdmin::MANAGE_ROLES_PERMISSIONS_UPDATE);

        Route::get('discord/role-mappings', [DiscordRoleMappingController::class, 'index'])
            ->name(RoutesWebAdmin::MANAGE_DISCORD_ROLE_MAPPINGS_INDEX);
        Route::post('discord/role-mappings', [DiscordRoleMappingController::class, 'store'])
            ->name(RoutesWebAdmin::MANAGE_DISCORD_ROLE_MAPPINGS_STORE);
        Route::put('discord/role-mappings/{discordRoleMapping}', [DiscordRoleMappingController::class, 'update'])
            ->name(RoutesWebAdmin::MANAGE_DISCORD_ROLE_MAPPINGS_UPDATE);
        Route::delete('discord/role-mappings/{discordRoleMapping}', [DiscordRoleMappingController::class, 'destroy'])
            ->name(RoutesWebAdmin::MANAGE_DISCORD_ROLE_MAPPINGS_DESTROY);

        Route::get('permissions', [PermissionsController::class, 'index'])->name(RoutesWebAdmin::MANAGE_PERMISSIONS_INDEX);
        Route::get('permissions/create', [PermissionsController::class, 'create'])
            ->name(RoutesWebAdmin::MANAGE_PERMISSIONS_CREATE);
        Route::post('permissions', [PermissionsController::class, 'store'])
            ->name(RoutesWebAdmin::MANAGE_PERMISSIONS_STORE);
        Route::get('permissions/{permission}/edit', [PermissionsController::class, 'edit'])
            ->name(RoutesWebAdmin::MANAGE_PERMISSIONS_EDIT);
        Route::put('permissions/{permission}', [PermissionsController::class, 'update'])
            ->name(RoutesWebAdmin::MANAGE_PERMISSIONS_UPDATE);
        Route::delete('permissions/{permission}', [PermissionsController::class, 'destroy'])
            ->name(RoutesWebAdmin::MANAGE_PERMISSIONS_DESTROY);

        Route::get('player-mail', [PlayerMailBroadcastController::class, 'index'])
            ->name(RoutesWebAdmin::MANAGE_PLAYER_MAIL_INDEX);
        Route::get('player-mail/create', [PlayerMailBroadcastController::class, 'create'])
            ->name(RoutesWebAdmin::MANAGE_PLAYER_MAIL_CREATE);
        Route::post('player-mail', [PlayerMailBroadcastController::class, 'storeFromManage'])
            ->middleware('throttle:player-mail-send')
            ->name(RoutesWebAdmin::MANAGE_PLAYER_MAIL_STORE);
        Route::get('player-mail/{broadcast}', [PlayerMailBroadcastController::class, 'show'])
            ->name(RoutesWebAdmin::MANAGE_PLAYER_MAIL_SHOW);
        Route::post('player-mail/broadcasts', [PlayerMailBroadcastController::class, 'store'])
            ->middleware('throttle:player-mail-send')
            ->name(RoutesWebAdmin::MANAGE_PLAYER_MAIL_BROADCASTS_STORE);

        Route::get('homes', [HomeController::class, 'index'])->name(RoutesWebAdmin::MANAGE_HOMES_INDEX);
        Route::get('homes/create', [HomeController::class, 'create'])
            ->name(RoutesWebAdmin::MANAGE_HOMES_CREATE);
        Route::post('homes', [HomeController::class, 'store'])
            ->name(RoutesWebAdmin::MANAGE_HOMES_STORE);
        Route::get('homes/{home}/edit', [HomeController::class, 'edit'])
            ->name(RoutesWebAdmin::MANAGE_HOMES_EDIT);
        Route::put('homes/{home}', [HomeController::class, 'update'])
            ->name(RoutesWebAdmin::MANAGE_HOMES_UPDATE);
        Route::delete('homes/{home}', [HomeController::class, 'destroy'])
            ->name(RoutesWebAdmin::MANAGE_HOMES_DESTROY);

        Route::get('badges/{badge}/accounts', [BadgeAccountsController::class, 'index'])
            ->name(RoutesWebAdmin::MANAGE_BADGES_ACCOUNTS);
        Route::resource('badges', BadgeController::class)
            ->names(RoutesWebAdmin::MANAGE_BADGES->value);

        Route::resource('donations', ManageDonationController::class)
            ->names(RoutesWebAdmin::MANAGE_DONATIONS->value);

        Route::resource('donation-perks', DonationPerkController::class)
            ->except(['show'])
            ->names(RoutesWebAdmin::MANAGE_DONATION_PERKS->value);

        Route::resource('servers', ServerController::class)
            ->except(['show'])
            ->names(RoutesWebAdmin::MANAGE_SERVERS->value);

        Route::resource('server-tokens', ServerTokenController::class)
            ->except(['show'])
            ->names(RoutesWebAdmin::MANAGE_SERVER_TOKENS->value);

        Route::resource('passport-clients', PassportClientController::class)
            ->except(['show'])
            ->names(RoutesWebAdmin::MANAGE_PASSPORT_CLIENTS->value);

        Route::post('passport-clients/{passport_client}/regenerate-secret', [PassportClientController::class, 'regenerateSecret'])
            ->name(RoutesWebAdmin::MANAGE_PASSPORT_CLIENTS_REGENERATE_SECRET);

        Route::resource('warnings', PlayerWarningController::class)
            ->names(RoutesWebAdmin::MANAGE_WARNINGS->value);

        Route::resource('ip-bans', GameIPBanController::class)
            ->except(['show'])
            ->names(RoutesWebAdmin::MANAGE_IP_BANS->value);

        Route::resource('player-bans', GamePlayerBanController::class)
            ->except(['show'])
            ->names(RoutesWebAdmin::MANAGE_PLAYER_BANS->value);
    });

Route::prefix('review')
    ->middleware([
        'auth',
        'activated',
        'mfa',
        'can:access-review',
        'require-mfa',
        EncryptHistoryMiddleware::class,
    ])
    ->group(function () {
        Route::get('/', ReviewHomeController::class)
            ->name(RoutesWebAdmin::REVIEW_INDEX);

        Route::prefix('builder-ranks')->group(function () {
            Route::get('/', [BuilderRanksController::class, 'index'])
                ->name(RoutesWebAdmin::REVIEW_BUILDER_RANKS);

            Route::prefix('{application}')->group(function () {
                Route::get('/', [BuilderRanksController::class, 'show'])->name(RoutesWebAdmin::REVIEW_BUILDER_RANKS_SHOW);
                Route::post('approve', [BuilderRanksController::class, 'approve'])->name(RoutesWebAdmin::REVIEW_BUILDER_RANKS);
                Route::post('deny', [BuilderRanksController::class, 'deny'])->name(RoutesWebAdmin::REVIEW_BUILDER_RANKS);
            });
        });

        Route::resource('ban-appeals', BanAppealController::class)
            ->only('index', 'show', 'update')
            ->names(RoutesWebAdmin::REVIEW_BAN_APPEALS->value);

        Route::get('player-reports', [PlayerReportController::class, 'index'])
            ->name(RoutesWebAdmin::REVIEW_PLAYER_REPORTS_INDEX);
        Route::get('player-reports/{playerReport}', [PlayerReportController::class, 'show'])
            ->name(RoutesWebAdmin::REVIEW_PLAYER_REPORTS_SHOW);
        Route::delete('player-reports/{playerReport}', [PlayerReportController::class, 'destroy'])
            ->name(RoutesWebAdmin::REVIEW_PLAYER_REPORTS_DESTROY);
        Route::get('player-reports/{playerReport}/assignable-accounts', [PlayerReportController::class, 'searchAssignableAccounts'])
            ->name(RoutesWebAdmin::REVIEW_PLAYER_REPORTS_ASSIGNABLE_ACCOUNTS_SEARCH);
        Route::put('player-reports/{playerReport}/assignees', [PlayerReportController::class, 'updateAssignees'])
            ->name(RoutesWebAdmin::REVIEW_PLAYER_REPORTS_ASSIGNEES_UPDATE);
        Route::put('player-reports/{playerReport}/visibility', [PlayerReportController::class, 'updateVisibility'])
            ->name(RoutesWebAdmin::REVIEW_PLAYER_REPORTS_VISIBILITY_UPDATE);
        Route::post('player-reports/{playerReport}/assignees/self', [PlayerReportController::class, 'assignToSelf'])
            ->name(RoutesWebAdmin::REVIEW_PLAYER_REPORTS_ASSIGNEES_SELF);
        Route::put('player-reports/{playerReport}/complete', [PlayerReportController::class, 'complete'])
            ->name(RoutesWebAdmin::REVIEW_PLAYER_REPORTS_COMPLETE);
        Route::get('player-reports/{playerReport}/attachments/{attachment}', [PlayerReportController::class, 'downloadAttachment'])
            ->name(RoutesWebAdmin::REVIEW_PLAYER_REPORTS_ATTACHMENTS_DOWNLOAD);
        Route::get('player-reports/{playerReport}/attachments/{attachment}/preview', [PlayerReportController::class, 'previewAttachment'])
            ->name(RoutesWebAdmin::REVIEW_PLAYER_REPORTS_ATTACHMENTS_PREVIEW);

        Route::prefix('security-alerts')->group(function () {
            Route::get('/', [SecurityAlertController::class, 'index'])->name(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_INDEX);
            Route::get('{securityAlert}', [SecurityAlertController::class, 'show'])->name(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_SHOW);
            Route::post('{securityAlert}/assignments/self', [SecurityAlertController::class, 'assignToSelf'])->name(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_ASSIGN_SELF);
            Route::delete('{securityAlert}/assignment', [SecurityAlertController::class, 'unassign'])->name(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_UNASSIGN);
            Route::post('{securityAlert}/investigate', [SecurityAlertController::class, 'investigate'])->name(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_INVESTIGATE);
            Route::post('{securityAlert}/close', [SecurityAlertController::class, 'close'])->name(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_CLOSE);
            Route::post('{securityAlert}/reopen', [SecurityAlertController::class, 'reopen'])->name(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_REOPEN);
            Route::post('{securityAlert}/notes', [SecurityAlertController::class, 'addNote'])->name(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_NOTES_STORE);
            Route::delete('{securityAlert}/notes/{activity}', [SecurityAlertController::class, 'deleteNote'])
                ->scopeBindings()
                ->name(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_NOTES_DESTROY);
        });
    });

Route::prefix('audit')
    ->middleware([
        'auth',
        'activated',
        'mfa',
        'can:access-audit',
        'require-mfa',
        EncryptHistoryMiddleware::class,
    ])
    ->group(function () {
        Route::get('/', [ActivityController::class, 'index'])
            ->name(RoutesWebAdmin::AUDITING_INDEX);

        Route::resource('activity', ActivityController::class)
            ->only(['index'])
            ->names(RoutesWebAdmin::AUDITING_ACTIVITY->value);

        Route::get('activity/audits/{audit}', [ActivityController::class, 'show'])
            ->name(RoutesWebAdmin::AUDITING_ACTIVITY_AUDIT_SHOW);

        Route::get('op-elevations', [PlayerOpElevationController::class, 'index'])
            ->name(RoutesWebAdmin::AUDITING_OP_ELEVATIONS_INDEX);

        Route::get('command-executions', [CommandExecutionController::class, 'index'])
            ->name(RoutesWebAdmin::AUDITING_COMMAND_EXECUTIONS_INDEX);

        Route::get('op-elevations/{elevation}', [PlayerOpElevationController::class, 'show'])
            ->whereNumber('elevation')
            ->name(RoutesWebAdmin::AUDITING_OP_ELEVATIONS_SHOW);

        Route::get('background-jobs', [BackgroundJobController::class, 'index'])
            ->name(RoutesWebAdmin::AUDITING_BACKGROUND_JOBS_INDEX);

        Route::get('background-jobs/runs', [BackgroundJobController::class, 'runs'])
            ->name(RoutesWebAdmin::AUDITING_BACKGROUND_JOBS_RUNS);

        Route::post('background-jobs/scheduled-tasks/{taskId}/queue', [BackgroundJobController::class, 'queueTask'])
            ->name(RoutesWebAdmin::AUDITING_BACKGROUND_JOBS_SCHEDULED_TASKS_QUEUE);

        Route::post('background-jobs/scheduled-tasks/{taskId}/run', [BackgroundJobController::class, 'runTask'])
            ->name(RoutesWebAdmin::AUDITING_BACKGROUND_JOBS_SCHEDULED_TASKS_RUN);

        Route::post('background-jobs/{run}/retry', [BackgroundJobController::class, 'retry'])
            ->name(RoutesWebAdmin::AUDITING_BACKGROUND_JOBS_RETRY);

        Route::get('background-jobs/{run}', [BackgroundJobController::class, 'show'])
            ->name(RoutesWebAdmin::AUDITING_BACKGROUND_JOBS_SHOW);

        Route::get('item-content-audits', [ItemContentAuditController::class, 'index'])
            ->name(RoutesWebAdmin::AUDITING_ITEM_CONTENT_AUDITS_INDEX);
    });
