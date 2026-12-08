<?php

namespace App;

use Admin9\OidcServer\Contracts\ReauthenticationHandler;
use Admin9\OidcServer\Services\IdTokenService;
use App\Core\Domains\Environment\Environment;
use App\Core\Domains\MinecraftUUID\Data\MinecraftUUID;
use App\Core\Domains\Scheduling\ScheduleRegistry;
use App\Core\Support\Passport\OidcIdTokenService;
use App\Core\Support\Passport\OidcReauthenticationHandler;
use App\Models\Account;
use App\Models\Badge;
use App\Models\BanAppeal;
use App\Models\BuilderRankApplication;
use App\Models\DiscordRoleMapping;
use App\Models\Donation;
use App\Models\DonationPerk;
use App\Models\DonationTier;
use App\Models\GameIPBan;
use App\Models\GamePlayerBan;
use App\Models\MinecraftBuild;
use App\Models\MinecraftHome;
use App\Models\MinecraftPlayer;
use App\Models\MinecraftWarp;
use App\Models\PlayerOpElevation;
use App\Models\PlayerWarning;
use App\Models\Role;
use App\Models\Server;
use App\Models\ServerToken;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ReauthenticationHandler::class, OidcReauthenticationHandler::class);
        $this->app->singleton(IdTokenService::class, OidcIdTokenService::class);
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        $this->app->afterResolving(Schedule::class, function (Schedule $schedule): void {
            $this->app->make(ScheduleRegistry::class)->register($schedule);
        });

        $this->enforceMorphMap();

        $this->bindBladeComponents();

        // Set a default date format for displaying Carbon instances in views
        Blade::stringable(function (Carbon $dateTime) {
            return $dateTime->format('j M Y H:i');
        });

        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(6)->by($request->ip());
        });

        RateLimiter::for('player-mail-send', function (Request $request) {
            $playerUuid = MinecraftUUID::tryParse((string) $request->route('minecraft_uuid'))?->trimmed();

            return Limit::perMinute(5)->by($playerUuid ?? 'invalid:'.$request->ip());
        });

        Password::defaults(function () {
            if (Environment::isLocalDev()) {
                return Password::min(4);
            }
            return Password::min(12)
                ->max(128)
                ->uncompromised();
        });
    }

    private function enforceMorphMap(): void
    {
        /**
         * Enforce that models are mapped to a key.
         *
         * Laravel stores the full namespace of models in the database by default. This is easily susceptible to
         * breakage, so instead we'll force that they be mapped to keys instead.
         *
         * @see https://github.com/laravel/framework/pull/38656
         */
        Relation::enforceMorphMap([
            'account' => Account::class,
            'badge' => Badge::class,
            'ban_appeal' => BanAppeal::class,
            'builder_rank_application' => BuilderRankApplication::class,
            'discord_role_mapping' => DiscordRoleMapping::class,
            'donation' => Donation::class,
            'donation_perk' => DonationPerk::class,
            'donation_tier' => DonationTier::class,
            'game_player_ban' => GamePlayerBan::class,
            'game_ip_ban' => GameIPBan::class,
            'minecraft_player' => MinecraftPlayer::class,
            'minecraft_build' => MinecraftBuild::class,
            'minecraft_home' => MinecraftHome::class,
            'minecraft_warp' => MinecraftWarp::class,
            'player_op_elevation' => PlayerOpElevation::class,
            'role' => Role::class,
            'server' => Server::class,
            'server_token' => ServerToken::class,
            'player_warning' => PlayerWarning::class,
        ]);
    }

    private function bindBladeComponents(): void
    {
        Blade::anonymousComponentPath(__DIR__.'/../resources/views/shared/components');
        Blade::anonymousComponentPath(__DIR__.'/../resources/views/front/components', prefix: 'front');
        Blade::anonymousComponentPath(__DIR__.'/../resources/views/admin/manage/components', prefix: 'manage');
    }
}
