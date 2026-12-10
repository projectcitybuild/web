<?php

use App\Http\Controllers\Api\v3\Bans\PlayerBanController;
use App\Http\Controllers\Api\v3\Builds\MinecraftBuildController;
use App\Http\Controllers\Api\v3\Builds\MinecraftBuildNameController;
use App\Http\Controllers\Api\v3\Builds\MinecraftBuildVoteController;
use App\Http\Controllers\Api\v3\Discord\DiscordRoleSyncController;
use App\Http\Controllers\Api\v3\Players\Homes\MinecraftPlayerHomeController;
use App\Http\Controllers\Api\v3\Players\Homes\MinecraftPlayerHomeLimitController;
use App\Http\Controllers\Api\v3\Players\Homes\MinecraftPlayerHomeNameController;
use App\Http\Controllers\Api\v3\Players\Mail\MinecraftPlayerMailController;
use App\Http\Controllers\Api\v3\Players\MinecraftPlayerBanController;
use App\Http\Controllers\Api\v3\Players\MinecraftPlayerController;
use App\Http\Controllers\Api\v3\Server\MinecraftCommandExecutionAuditController;
use App\Http\Controllers\Api\v3\Server\MinecraftConfigController;
use App\Http\Controllers\Api\v3\Server\MinecraftConnectionAuthController;
use App\Http\Controllers\Api\v3\Server\MinecraftConnectionEndController;
use App\Http\Controllers\Api\v3\Server\MinecraftItemContentAuditController;
use App\Http\Controllers\Api\v3\Server\MinecraftOpAuditController;
use App\Http\Controllers\Api\v3\Server\MinecraftOpElevationController;
use App\Http\Controllers\Api\v3\Server\MinecraftPlayerKillController;
use App\Http\Controllers\Api\v3\Server\MinecraftPlayerNicknameChangeController;
use App\Http\Controllers\Api\v3\Server\MinecraftPlayerWorldTimeController;
use App\Http\Controllers\Api\v3\Server\MinecraftRegisterController;
use App\Http\Controllers\Api\v3\Server\MinecraftSecurityAlertController;
use App\Http\Controllers\Api\v3\Server\MinecraftStatsController;
use App\Http\Controllers\Api\v3\Server\MinecraftVoteController;
use App\Http\Controllers\Api\v3\Warps\MinecraftWarpController;
use App\Http\Controllers\Api\v3\Warps\MinecraftWarpNameController;
use App\Http\Middleware\EnsureDiscordIntegrationClient;
use App\Http\Routes\RoutesApi;
use Illuminate\Support\Facades\Route;

Route::domain(config('app.api_url'))->group(function () {
    Route::get('/', fn () => ['status' => 'ok']);

    Route::get('version', fn () => response()->json([
        'name' => config('app.name'),
        'version' => config('app.version'),
        'commit' => config('app.commit'),
        'environment' => config('app.env'),
    ]))->name(RoutesApi::VERSION);

    Route::prefix('v3')->name(RoutesApi::V3)->group(function () {
        Route::prefix('discord')
            ->middleware(EnsureDiscordIntegrationClient::using('discord.roles.sync'))
            ->name(RoutesApi::DISCORD)
            ->group(function () {
                Route::get('users/{discordUserId}/roles', [DiscordRoleSyncController::class, 'show'])
                    ->where('discordUserId', '[0-9]{17,20}')
                    ->name(RoutesApi::USERS_ROLES);
            });

        Route::prefix('server')
            ->middleware('require-server-token')
            ->group(function () {
                Route::get('config', MinecraftConfigController::class);
                Route::post('connection/authorize', MinecraftConnectionAuthController::class);
                Route::post('connection/end', MinecraftConnectionEndController::class);
                Route::post('stats', [MinecraftStatsController::class, 'store']);
                Route::post('stats/kills', [MinecraftPlayerKillController::class, 'store']);
                Route::post('stats/world-times', [MinecraftPlayerWorldTimeController::class, 'store']);
                Route::post('players/nickname-changes', [MinecraftPlayerNicknameChangeController::class, 'store']);
                Route::post('votes', [MinecraftVoteController::class, 'store']);
                Route::post('pim/op/grant', [MinecraftOpElevationController::class, 'grant']);
                Route::post('pim/op/revoke', [MinecraftOpElevationController::class, 'revoke']);
                Route::post('audit/command-executions', [MinecraftCommandExecutionAuditController::class, 'store']);
                Route::post('audit/item-content', [MinecraftItemContentAuditController::class, 'store']);
                Route::post('alerts', [MinecraftSecurityAlertController::class, 'store']);

                Route::post('register', [MinecraftRegisterController::class, 'store'])
                    ->middleware('throttle:3,1');

                Route::put('register', [MinecraftRegisterController::class, 'update'])
                    ->middleware('throttle:12,1');

                Route::post('audit/command/op', [MinecraftOpAuditController::class, 'store']);
            });

        Route::prefix('bans/uuid')
            ->middleware('require-server-token')
            ->group(function () {
                Route::post('/', [PlayerBanController::class, 'store']);
                Route::put('{banId}', [PlayerBanController::class, 'update']);
                Route::delete('{banId}', [PlayerBanController::class, 'delete']);
            });

        Route::prefix('builds')->group(function () {
            Route::get('/', [MinecraftBuildController::class, 'index']);
            Route::post('/', [MinecraftBuildController::class, 'store'])
                ->middleware('require-server-token');
            Route::get('names', [MinecraftBuildNameController::class, 'index']);

            Route::get('{build}', [MinecraftBuildController::class, 'show']);
            Route::put('{build}', [MinecraftBuildController::class, 'update'])
                ->middleware('require-server-token');
            Route::delete('{build}', [MinecraftBuildController::class, 'destroy'])
                ->middleware('require-server-token');
            Route::patch('{build}/set', [MinecraftBuildController::class, 'patch'])
                ->middleware('require-server-token');

            Route::post('{build}/vote', [MinecraftBuildVoteController::class, 'store'])
                ->middleware('require-server-token');
            Route::delete('{build}/vote', [MinecraftBuildVoteController::class, 'destroy'])
                ->middleware('require-server-token');
        });

        Route::prefix('warps')->group(function () {
            Route::get('/', [MinecraftWarpController::class, 'index']);
            Route::post('/', [MinecraftWarpController::class, 'store']);
            Route::get('names', [MinecraftWarpNameController::class, 'index']);
            Route::get('all', [MinecraftWarpController::class, 'bulk']);

            Route::get('{warp}', [MinecraftWarpController::class, 'show']);
            Route::put('{warp}', [MinecraftWarpController::class, 'update'])
                ->middleware('require-server-token');
            Route::delete('{warp}', [MinecraftWarpController::class, 'destroy'])
                ->middleware('require-server-token');
        });

        Route::prefix('players/{minecraft_uuid}')->group(function () {
            Route::get('/', [MinecraftPlayerController::class, 'show']);
            Route::patch('/', [MinecraftPlayerController::class, 'update'])
                ->middleware('require-server-token');

            Route::get('bans', [MinecraftPlayerBanController::class, 'index']);

            Route::prefix('mail')
                ->middleware('require-server-token')
                ->name(RoutesApi::PLAYERS_MAIL)
                ->group(function () {
                    Route::get('/', [MinecraftPlayerMailController::class, 'index'])->name(RoutesApi::INDEX);
                    Route::post('/', [MinecraftPlayerMailController::class, 'store'])
                        ->middleware('throttle:player-mail-send')
                        ->name(RoutesApi::STORE);
                    Route::get('unread-count', [MinecraftPlayerMailController::class, 'unreadCount'])
                        ->name(RoutesApi::UNREAD_COUNT);
                    Route::get('{mailId}', [MinecraftPlayerMailController::class, 'show'])
                        ->whereNumber('mailId')
                        ->name(RoutesApi::SHOW);
                    Route::patch('{mailId}/read', [MinecraftPlayerMailController::class, 'markRead'])
                        ->whereNumber('mailId')
                        ->name(RoutesApi::READ);
                    Route::patch('{mailId}/unread', [MinecraftPlayerMailController::class, 'markUnread'])
                        ->whereNumber('mailId')
                        ->name(RoutesApi::UNREAD);
                    Route::delete('{mailId}', [MinecraftPlayerMailController::class, 'destroy'])
                        ->whereNumber('mailId')
                        ->name(RoutesApi::DESTROY);
                });

            Route::prefix('homes')->group(function () {
                Route::get('/', [MinecraftPlayerHomeController::class, 'index']);
                Route::post('/', [MinecraftPlayerHomeController::class, 'store'])
                    ->middleware('require-server-token');
                Route::get('names', [MinecraftPlayerHomeNameController::class, 'index']);
                Route::get('limit', MinecraftPlayerHomeLimitController::class);

                Route::get('{home}', [MinecraftPlayerHomeController::class, 'show']);
                Route::put('{home}', [MinecraftPlayerHomeController::class, 'update'])
                    ->middleware('require-server-token');
                Route::delete('{home}', [MinecraftPlayerHomeController::class, 'destroy'])
                    ->middleware('require-server-token');
            });
        });
    });
});
