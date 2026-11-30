<?php

namespace App\Http\Controllers\Front;

use App\Domains\Instagram\InstagramAuth;
use App\Domains\Instagram\InstagramMediaFeed;
use App\Models\MinecraftPlayer;
use App\Models\MinecraftPlayerSession;
use Illuminate\Database\Query\JoinClause;
use Illuminate\View\View;

class HomeController
{
    public function __invoke(InstagramMediaFeed $instagramMediaFeed, InstagramAuth $instagramAuth): View
    {
        $latestSessions = MinecraftPlayerSession::query()
            ->select('player_id')
            ->selectRaw('MAX(starts_at) as latest_starts_at')
            ->groupBy('player_id');

        $recentPlayers = MinecraftPlayer::query()
            ->joinSub($latestSessions, 'latest_sessions', function (JoinClause $join): void {
                $join->on('players.id', '=', 'latest_sessions.player_id');
            })
            ->with(['latestSession', 'account.roles'])
            ->orderByDesc('latest_sessions.latest_starts_at')
            ->orderByDesc('players.id')
            ->limit(16)
            ->get(['players.*']);

        $instagramFeedConfigured = $instagramAuth->isConfigured();
        $instagramImages = $instagramFeedConfigured
            ? $instagramMediaFeed->latestImages()
            : null;

        return view('front.pages.home.index', [
            'recentPlayers' => $recentPlayers,
            'instagramFeedConfigured' => $instagramFeedConfigured,
            'instagramImages' => $instagramImages,
        ]);
    }
}
