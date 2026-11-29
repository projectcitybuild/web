<?php

namespace App\Domains\Analytics\Services;

use Illuminate\Support\Facades\DB;

class PlayerCountryDistribution
{
    private const PERIOD_DAYS = 90;

    /**
     * @return array{
     *     period_days: int,
     *     total_players: int,
     *     players_with_country: int,
     *     earliest_activity_date: ?string,
     *     countries: array<int, array{country_code: string, players: int}>
     * }
     */
    public function execute(): array
    {
        $today = now('UTC')->startOfDay();
        $startOfPeriod = $today->copy()->subDays(self::PERIOD_DAYS - 1);
        $endOfPeriod = $today->copy()->addDay();
        $startDate = $startOfPeriod->toDateString();
        $endDate = $today->toDateString();

        $playerCountryTotals = DB::table('minecraft_player_country_activity')
            ->select('player_id', 'country_code')
            ->selectRaw('SUM(connections) AS total_connections')
            ->selectRaw('MAX(activity_date) AS most_recent_date')
            ->whereBetween('activity_date', [$startDate, $endDate])
            ->groupBy('player_id', 'country_code');

        $rankedPlayerCountries = DB::query()
            ->fromSub($playerCountryTotals, 'player_country_totals')
            ->select('player_id', 'country_code', 'total_connections', 'most_recent_date')
            ->selectRaw(
                'ROW_NUMBER() OVER (
                    PARTITION BY player_id
                    ORDER BY total_connections DESC, most_recent_date DESC, country_code ASC
                ) AS country_rank'
            );

        $countries = DB::query()
            ->fromSub($rankedPlayerCountries, 'ranked_player_countries')
            ->where('country_rank', 1)
            ->select('country_code')
            ->selectRaw('COUNT(*) AS players')
            ->groupBy('country_code')
            ->orderBy('country_code')
            ->get()
            ->map(fn (object $country): array => [
                'country_code' => $country->country_code,
                'players' => (int) $country->players,
            ])
            ->all();

        $activity = DB::table('minecraft_player_country_activity')
            ->whereBetween('activity_date', [$startDate, $endDate]);

        return [
            'period_days' => self::PERIOD_DAYS,
            'total_players' => DB::table('players')
                ->whereNotNull('last_connected_at')
                ->where('last_connected_at', '>=', $startOfPeriod)
                ->where('last_connected_at', '<', $endOfPeriod)
                ->count(),
            'players_with_country' => (clone $activity)->distinct()->count('player_id'),
            'earliest_activity_date' => $activity->min('activity_date'),
            'countries' => $countries,
        ];
    }
}
