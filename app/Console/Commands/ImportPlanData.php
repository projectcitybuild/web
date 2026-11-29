<?php

namespace App\Console\Commands;

use App\Core\Domains\MinecraftUUID\Data\MinecraftUUID;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Telescope\Telescope;
use Ramsey\Uuid\Uuid;
use RuntimeException;
use Symfony\Component\Console\Helper\ProgressBar;

#[Signature('plan:import {--source=plan_import} {--chunk=100}')]
#[Description('Import supported Plan player history and statistics')]
final class ImportPlanData extends Command
{
    private const MAX_TIMESTAMP_MILLISECONDS = 253402300799999;
    private const IMPORT_MARKER_TTL_DAYS = 30;

    /**
     * Plan world ID => Minecraft world UUID. Add each real UUID before importing world times.
     *
     * @var array<int, string>
     */
    private const PLAN_WORLD_UUIDS = [
        2 => '531ea1a8-9e27-4991-ad91-1df781466a57', // NEWSPAWN -> new_spawn
        8 => '858a1b35-18dd-433a-aae8-61706b69f31f', // Maps
        15 => '6e00f80a-cea7-4ebd-8cc7-6ef673fa4129', // Survival_nether
        16 => 'c0b5014f-2aae-4b5c-a3b4-a0d42934f2ba', // Survival_the_end
        17 => '37582e6f-3a3c-46d2-bd11-e4468a6ac820', // Monarch
        18 => 'a0dffb85-5f21-401c-924d-a3baa41fc052', // big_city_2020
        20 => 'f5e96b16-10c6-41f2-bdea-e5dc036b9573', // Survival
        21 => '91eb3153-120f-4429-a0ac-5e139095f3c6', // Market
        23 => '858a1b35-18dd-433a-aae8-61706b69f31f', // Playground -> Maps
        24 => '8c5ffa08-efea-45a2-89a9-db1fb4dd5713', // Arcade
        25 => 'a4c2e75f-7782-46c8-975e-4f2d6881a024', // Dev -> archive
        26 => '91e0e875-507b-4ed9-bfc5-e925ad9863fc', // hub
        30 => 'a4c2e75f-7782-46c8-975e-4f2d6881a024', // Dev2 -> archive
        31 => 'f5e96b16-10c6-41f2-bdea-e5dc036b9573', // Survival
        32 => '91eb3153-120f-4429-a0ac-5e139095f3c6', // Market
        37 => '6e00f80a-cea7-4ebd-8cc7-6ef673fa4129', // Survival_nether
        38 => 'c0b5014f-2aae-4b5c-a3b4-a0d42934f2ba', // Survival_the_end
        39 => '8c5ffa08-efea-45a2-89a9-db1fb4dd5713', // Arcade
        40 => '8c5ffa08-efea-45a2-89a9-db1fb4dd5713', // Arcade
        41 => 'a0dffb85-5f21-401c-924d-a3baa41fc052', // creative_epsilon -> big_city_2020
        42 => '2a789630-0524-43dc-866c-c096ae8be294', // blockbuster_build_off -> events
        43 => '2e7170ec-f2ff-419d-8995-2a48a6d3cf7c', // petewolf50
        44 => '7fd9aacf-e07d-453e-989d-b53b30ed06f7', // cyberpunk
        48 => '531ea1a8-9e27-4991-ad91-1df781466a57', // new_spawn
        50 => '2a789630-0524-43dc-866c-c096ae8be294', // world_expo_2024 -> events
        54 => '6ead18d0-cf58-40d2-852b-876a50738919', // guest
        57 => 'a7640f16-6242-492a-8c8a-70e92cead139', // creative_2025
        58 => '8c5ffa08-efea-45a2-89a9-db1fb4dd5713', // Arcade
    ];

    private array $counts = [
        'players_created' => 0,
        'sessions_imported' => 0,
        'kills_imported' => 0,
        'nicknames_imported' => 0,
        'player_totals_imported' => 0,
        'world_times_imported' => 0,
        'votes_imported' => 0,
        'already_imported' => 0,
        'unmatched_records' => 0,
        'unmapped_world_times' => 0,
        'invalid_records' => 0,
    ];

    public function handle(): int
    {
        if (class_exists(Telescope::class)) {
            Telescope::stopRecording();
        }

        $sourceName = (string) $this->option('source');
        $chunkSize = (int) $this->option('chunk');
        $sourceConfig = config("database.connections.{$sourceName}");

        if ($sourceName === '' || ! is_array($sourceConfig)) {
            $this->error("Database connection [{$sourceName}] is not configured.");

            return self::FAILURE;
        }

        if ($chunkSize < 1 || $chunkSize > 5000) {
            $this->error('The chunk size must be between 1 and 5000.');

            return self::FAILURE;
        }

        $targetName = DB::getDefaultConnection();

        if ($sourceName === $targetName) {
            $this->error('The Plan source and application database must use separate connections.');

            return self::FAILURE;
        }

        $source = DB::connection($sourceName);
        $target = DB::connection($targetName);

        if (
            $source->getDatabaseName() === $target->getDatabaseName()
            && $source->getConfig('host') === $target->getConfig('host')
            && (string) $source->getConfig('port') === (string) $target->getConfig('port')
        ) {
            $this->error('The Plan source and application database point to the same database.');

            return self::FAILURE;
        }

        foreach ([
            'plan_users',
            'plan_sessions',
            'plan_kills',
            'plan_nicknames',
            'plan_world_times',
            'plan_votes',
        ] as $table) {
            if (! Schema::connection($sourceName)->hasTable($table)) {
                $this->error("Required Plan source table [{$table}] does not exist.");

                return self::FAILURE;
            }
        }

        $totalRecords = $source->table('plan_users')->count() * 2;

        foreach ([
            'plan_sessions',
            'plan_kills',
            'plan_nicknames',
            'plan_world_times',
            'plan_votes',
        ] as $table) {
            $totalRecords += $source->table($table)->count();
        }

        $this->line('Importing Plan records...');
        $progressBar = null;

        if ($totalRecords > 0) {
            $progressBar = $this->output->createProgressBar($totalRecords);
            $progressBar->start();
        } else {
            $this->line('No Plan records to process.');
        }

        $this->importPlayers($source, $target, $chunkSize, $progressBar);
        $this->importSessions($source, $target, $chunkSize, $progressBar);
        $this->importKills($source, $target, $chunkSize, $progressBar);
        $this->importNicknames($source, $target, $chunkSize, $progressBar);
        $this->importPlayerTotals($source, $target, $chunkSize, $progressBar);
        $this->importWorldTimes($source, $target, $chunkSize, $progressBar);
        $this->importVotes($source, $target, $chunkSize, $progressBar);

        $progressBar?->finish();
        $this->newLine();

        foreach ($this->counts as $label => $count) {
            $this->line(str_replace('_', ' ', ucfirst($label)).": {$count}");
        }

        if ($this->counts['unmapped_world_times'] > 0) {
            $this->warn('World-time rows without a valid entry in PLAN_WORLD_UUIDS were skipped.');
        }

        if ($this->counts['votes_imported'] > 0) {
            $this->warn('Legacy votes use the import timestamp because Plan does not store individual vote timestamps.');
        }

        $this->warn('Ping/TPS data, geolocations, server metadata, and Plan web/extension data are not imported.');

        return self::SUCCESS;
    }

    private function importPlayers(Connection $source, Connection $target, int $chunkSize, ?ProgressBar $progressBar): void
    {
        $source->table('plan_users')
            ->select(['id', 'uuid', 'name', 'registered'])
            ->orderBy('id')
            ->chunkById($chunkSize, function (Collection $users) use ($target, $progressBar): void {
                $players = [];

                foreach ($users as $user) {
                    $uuid = $this->normalizeUuid((string) $user->uuid);

                    if ($uuid === null) {
                        $this->counts['invalid_records']++;

                        continue;
                    }

                    $registeredAt = $this->timestamp((int) $user->registered);
                    $players[$uuid] = [
                        'uuid' => $uuid,
                        'alias' => $user->name,
                        'created_at' => $registeredAt,
                        'updated_at' => $registeredAt,
                    ];
                }

                if ($players === []) {
                    $progressBar?->advance($users->count());

                    return;
                }

                $existingUuids = $target->table('players')
                    ->whereIn('uuid', array_keys($players))
                    ->pluck('uuid')
                    ->map(fn (string $uuid): string => strtolower($uuid))
                    ->all();

                $newPlayers = array_values(array_filter(
                    $players,
                    fn (array $player): bool => ! in_array($player['uuid'], $existingUuids, true),
                ));

                if ($newPlayers !== []) {
                    $target->transaction(fn () => $target->table('players')->insert($newPlayers));
                    $this->counts['players_created'] += count($newPlayers);
                }

                $progressBar?->advance($users->count());
            }, 'id');
    }

    private function importSessions(Connection $source, Connection $target, int $chunkSize, ?ProgressBar $progressBar): void
    {
        $source->table('plan_sessions')
            ->select(['id', 'user_id', 'session_start', 'session_end', 'afk_time', 'deaths', 'mob_kills'])
            ->orderBy('id')
            ->chunkById($chunkSize, function (Collection $sessions) use ($source, $target, $progressBar): void {
                $sourceUserIds = $sessions->pluck('user_id')->unique()->all();
                $sourceUsers = $source->table('plan_users')
                    ->whereIn('id', $sourceUserIds)
                    ->get(['id', 'uuid'])
                    ->keyBy('id');
                $uuids = $sourceUsers->mapWithKeys(fn (object $user): array => [
                    $user->id => $this->normalizeUuid((string) $user->uuid),
                ]);
                $playerIds = $this->playerIdsForUuids($target, $uuids->filter()->unique()->values()->all());
                $sourceIds = $sessions->map(fn (object $session): string => (string) $session->id)->all();
                $importedIds = $this->alreadyImported('plan_sessions', $sourceIds);
                $records = [];
                $markers = [];

                foreach ($sessions as $session) {
                    if (in_array((string) $session->id, $importedIds, true)) {
                        $this->counts['already_imported']++;

                        continue;
                    }

                    $uuid = $uuids->get($session->user_id);
                    $startsAt = $this->timestamp((int) $session->session_start);
                    $endsAt = $this->timestamp((int) $session->session_end);
                    $durationMilliseconds = (int) $session->session_end - (int) $session->session_start;

                    if (
                        $uuid === null
                        || $startsAt === null
                        || $endsAt === null
                        || $durationMilliseconds < 0
                        || min((int) $session->afk_time, (int) $session->deaths, (int) $session->mob_kills) < 0
                    ) {
                        $this->counts['invalid_records']++;

                        continue;
                    }

                    $playerId = $playerIds[$uuid] ?? null;

                    if ($playerId === null) {
                        $this->counts['unmatched_records']++;

                        continue;
                    }

                    $records[] = [
                        'player_id' => $playerId,
                        'seconds' => intdiv($durationMilliseconds, 1000),
                        'starts_at' => $startsAt,
                        'ends_at' => $endsAt,
                    ];
                    $markers[] = $this->marker('plan_sessions', (string) $session->id);
                }

                $this->insertRecords($target, 'minecraft_player_sessions', $records, $markers);
                $this->counts['sessions_imported'] += count($records);
                $progressBar?->advance($sessions->count());
            }, 'id');
    }

    private function importKills(Connection $source, Connection $target, int $chunkSize, ?ProgressBar $progressBar): void
    {
        $source->table('plan_kills')
            ->select(['id', 'killer_uuid', 'victim_uuid', 'weapon', 'date'])
            ->orderBy('id')
            ->chunkById($chunkSize, function (Collection $kills) use ($target, $progressBar): void {
                $uuids = [];

                foreach ($kills as $kill) {
                    $uuids[] = $this->normalizeUuid((string) $kill->killer_uuid);
                    $uuids[] = $this->normalizeUuid((string) $kill->victim_uuid);
                }

                $playerIds = $this->playerIdsForUuids($target, array_values(array_filter($uuids)));
                $sourceIds = $kills->map(fn (object $kill): string => (string) $kill->id)->all();
                $importedIds = $this->alreadyImported('plan_kills', $sourceIds);
                $records = [];
                $markers = [];

                foreach ($kills as $kill) {
                    if (in_array((string) $kill->id, $importedIds, true)) {
                        $this->counts['already_imported']++;

                        continue;
                    }

                    $killerUuid = $this->normalizeUuid((string) $kill->killer_uuid);
                    $victimUuid = $this->normalizeUuid((string) $kill->victim_uuid);
                    $killedAt = $this->timestamp((int) $kill->date);

                    if ($killerUuid === null || $victimUuid === null || $killedAt === null) {
                        $this->counts['invalid_records']++;

                        continue;
                    }

                    $killerId = $playerIds[$killerUuid] ?? null;
                    $victimId = $playerIds[$victimUuid] ?? null;

                    if ($killerId === null || $victimId === null) {
                        $this->counts['unmatched_records']++;

                        continue;
                    }

                    $records[] = [
                        'event_id' => Uuid::uuid5(Uuid::NAMESPACE_URL, 'plan-import-kill:'.$kill->id)->toString(),
                        'player_id' => $killerId,
                        'victim_player_id' => $victimId,
                        'weapon' => $kill->weapon,
                        'killed_at' => $killedAt,
                    ];
                    $markers[] = $this->marker('plan_kills', (string) $kill->id);
                }

                $this->insertRecords($target, 'minecraft_player_kills', $records, $markers);
                $this->counts['kills_imported'] += count($records);
                $progressBar?->advance($kills->count());
            }, 'id');
    }

    private function importNicknames(Connection $source, Connection $target, int $chunkSize, ?ProgressBar $progressBar): void
    {
        $source->table('plan_nicknames')
            ->select(['id', 'uuid', 'nickname', 'last_used'])
            ->orderBy('id')
            ->chunkById($chunkSize, function (Collection $nicknames) use ($target, $progressBar): void {
                $uuids = $nicknames
                    ->map(fn (object $nickname): ?string => $this->normalizeUuid((string) $nickname->uuid))
                    ->filter()
                    ->unique()
                    ->values()
                    ->all();
                $playerIds = $this->playerIdsForUuids($target, $uuids);
                $sourceIds = $nicknames->map(fn (object $nickname): string => (string) $nickname->id)->all();
                $importedIds = $this->alreadyImported('plan_nicknames', $sourceIds);
                $records = [];
                $markers = [];

                foreach ($nicknames as $nickname) {
                    if (in_array((string) $nickname->id, $importedIds, true)) {
                        $this->counts['already_imported']++;

                        continue;
                    }

                    $uuid = $this->normalizeUuid((string) $nickname->uuid);
                    $changedAt = $this->timestamp((int) $nickname->last_used);

                    if ($uuid === null || $changedAt === null) {
                        $this->counts['invalid_records']++;

                        continue;
                    }

                    $playerId = $playerIds[$uuid] ?? null;

                    if ($playerId === null) {
                        $this->counts['unmatched_records']++;

                        continue;
                    }

                    $records[] = [
                        'player_id' => $playerId,
                        'new_nickname' => $nickname->nickname,
                        'changed_at' => $changedAt,
                    ];
                    $markers[] = $this->marker('plan_nicknames', (string) $nickname->id);
                }

                $this->insertRecords($target, 'minecraft_player_nickname_changes', $records, $markers);
                $this->counts['nicknames_imported'] += count($records);
                $progressBar?->advance($nicknames->count());
            }, 'id');
    }

    private function importWorldTimes(Connection $source, Connection $target, int $chunkSize, ?ProgressBar $progressBar): void
    {
        $source->table('plan_world_times')
            ->select([
                'id',
                'user_id',
                'world_id',
                'creative_time',
                'survival_time',
                'adventure_time',
                'spectator_time',
            ])
            ->orderBy('id')
            ->chunkById($chunkSize, function (Collection $worldTimes) use ($source, $target, $progressBar): void {
                $sourceUserIds = $worldTimes->pluck('user_id')->unique()->all();
                $sourceUsers = $source->table('plan_users')
                    ->whereIn('id', $sourceUserIds)
                    ->get(['id', 'uuid'])
                    ->keyBy('id');
                $uuids = $sourceUsers->mapWithKeys(fn (object $user): array => [
                    $user->id => $this->normalizeUuid((string) $user->uuid),
                ]);
                $playerIds = $this->playerIdsForUuids($target, $uuids->filter()->unique()->values()->all());
                $sourceIds = $worldTimes->map(fn (object $worldTime): string => (string) $worldTime->id)->all();
                $importedIds = $this->alreadyImported('plan_world_times', $sourceIds);
                $groupedTimes = [];
                $markers = [];

                foreach ($worldTimes as $worldTime) {
                    if (in_array((string) $worldTime->id, $importedIds, true)) {
                        $this->counts['already_imported']++;

                        continue;
                    }

                    $uuid = $uuids->get($worldTime->user_id);
                    $worldUuid = self::PLAN_WORLD_UUIDS[(int) $worldTime->world_id] ?? null;
                    $normalizedWorldUuid = $worldUuid === null ? null : $this->normalizeUuid($worldUuid);

                    if ($normalizedWorldUuid === null) {
                        if ($worldUuid === null) {
                            $this->counts['unmapped_world_times']++;
                        } else {
                            $this->counts['invalid_records']++;
                        }

                        continue;
                    }

                    $playerId = $uuid === null ? null : ($playerIds[$uuid] ?? null);

                    if ($playerId === null) {
                        $this->counts['unmatched_records']++;

                        continue;
                    }

                    $times = [
                        'creative_time' => (int) $worldTime->creative_time,
                        'survival_time' => (int) $worldTime->survival_time,
                        'adventure_time' => (int) $worldTime->adventure_time,
                        'spectator_time' => (int) $worldTime->spectator_time,
                    ];

                    if (min($times) < 0) {
                        $this->counts['invalid_records']++;

                        continue;
                    }

                    $worldUuid = (new MinecraftUUID($normalizedWorldUuid))->full();
                    $groupKey = $playerId.'|'.$worldUuid;
                    $groupedTimes[$groupKey] ??= [
                        'player_id' => $playerId,
                        'world_uuid' => $worldUuid,
                        'creative_time' => 0,
                        'survival_time' => 0,
                        'adventure_time' => 0,
                        'spectator_time' => 0,
                    ];

                    foreach ($times as $column => $milliseconds) {
                        $groupedTimes[$groupKey][$column] += intdiv($milliseconds, 1000);
                    }

                    $markers[] = $this->marker('plan_world_times', (string) $worldTime->id);
                }

                if ($markers === []) {
                    $progressBar?->advance($worldTimes->count());

                    return;
                }

                $target->transaction(function () use ($target, $groupedTimes): void {
                    foreach ($groupedTimes as $worldTime) {
                        $current = $target->table('minecraft_player_world_times')
                            ->where('player_id', $worldTime['player_id'])
                            ->where('world_uuid', $worldTime['world_uuid'])
                            ->lockForUpdate()
                            ->first(['creative_time', 'survival_time', 'adventure_time', 'spectator_time']);

                        $updatedTimes = [];

                        foreach (['creative_time', 'survival_time', 'adventure_time', 'spectator_time'] as $column) {
                            $updatedTimes[$column] = (int) ($current->{$column} ?? 0) + $worldTime[$column];

                            if ($updatedTimes[$column] > 4294967295) {
                                throw new RuntimeException("Imported Plan world time exceeds the [{$column}] column limit for player [{$worldTime['player_id']}].");
                            }
                        }

                        if ($current === null) {
                            $target->table('minecraft_player_world_times')->insert([
                                'player_id' => $worldTime['player_id'],
                                'world_uuid' => $worldTime['world_uuid'],
                            ] + $updatedTimes);
                        } else {
                            $target->table('minecraft_player_world_times')
                                ->where('player_id', $worldTime['player_id'])
                                ->where('world_uuid', $worldTime['world_uuid'])
                                ->update($updatedTimes);
                        }
                    }

                });

                $this->markImported($markers);
                $this->counts['world_times_imported'] += count($markers);
                $progressBar?->advance($worldTimes->count());
            }, 'id');
    }

    private function importVotes(Connection $source, Connection $target, int $chunkSize, ?ProgressBar $progressBar): void
    {
        $importedAt = Carbon::parse('2022-05-31', 'UTC');
        $votedAt = $importedAt->toDateTimeString();
        $sourceTimestamp = $importedAt->getTimestampMs();

        $source->table('plan_votes')
            ->select(['id', 'user_name', 'service', 'votes'])
            ->orderBy('id')
            ->chunkById($chunkSize, function (Collection $voteAggregates) use ($source, $target, $votedAt, $sourceTimestamp, $progressBar): void {
                $names = $voteAggregates
                    ->map(fn (object $vote): string => (string) $vote->user_name)
                    ->unique()
                    ->values()
                    ->all();
                $playerIdsByName = $this->playerIdsForVoteNames($source, $target, $names);
                $sourceIds = $voteAggregates->map(fn (object $vote): string => (string) $vote->id)->all();
                $importedIds = $this->alreadyImported('plan_votes', $sourceIds);

                foreach ($voteAggregates as $vote) {
                    if (in_array((string) $vote->id, $importedIds, true)) {
                        $this->counts['already_imported']++;

                        continue;
                    }

                    $voteCount = (int) $vote->votes;
                    $playerId = $playerIdsByName[mb_strtolower((string) $vote->user_name)] ?? null;

                    if ($voteCount < 0) {
                        $this->counts['invalid_records']++;

                        continue;
                    }

                    if ($playerId === null) {
                        $this->counts['unmatched_records']++;

                        continue;
                    }

                    $target->transaction(function () use ($target, $vote, $voteCount, $playerId, $votedAt, $sourceTimestamp): void {
                        $records = [];

                        for ($voteNumber = 1; $voteNumber <= $voteCount; $voteNumber++) {
                            $records[] = [
                                'player_id' => $playerId,
                                'event_id' => Uuid::uuid5(
                                    Uuid::NAMESPACE_URL,
                                    'plan-import-vote:'.$vote->id.':'.$voteNumber,
                                )->toString(),
                                'service_name' => 'legacy',
                                'address' => 'legacy',
                                'source_timestamp' => $sourceTimestamp,
                                'voted_at' => $votedAt,
                                'additional_data' => json_encode([
                                    'source' => 'Plan aggregate import',
                                    'source_vote_id' => (int) $vote->id,
                                    'source_service' => $vote->service,
                                    'source_vote_count' => $voteCount,
                                    'vote_number' => $voteNumber,
                                    'timestamp_note' => 'Plan supplied no individual vote timestamp; 2022-05-31 is used.',
                                ], JSON_THROW_ON_ERROR),
                                'created_at' => $votedAt,
                                'updated_at' => $votedAt,
                            ];

                            if (count($records) === 500) {
                                $target->table('minecraft_votes')->insert($records);
                                $records = [];
                            }
                        }

                        if ($records !== []) {
                            $target->table('minecraft_votes')->insert($records);
                        }

                    });

                    $this->markImported([
                        $this->marker('plan_votes', (string) $vote->id),
                    ]);
                    $this->counts['votes_imported'] += $voteCount;
                }

                $progressBar?->advance($voteAggregates->count());
            }, 'id');
    }

    /**
     * @param  array<int, string>  $names
     * @return array<string, int>
     */
    private function playerIdsForVoteNames(Connection $source, Connection $target, array $names): array
    {
        $names = array_values(array_unique(array_filter($names)));

        if ($names === []) {
            return [];
        }

        $uuidsByName = [];
        $sourceUsers = $source->table('plan_users')
            ->whereIn('name', $names)
            ->get(['name', 'uuid']);
        $sourceNicknames = $source->table('plan_nicknames')
            ->whereIn('nickname', $names)
            ->get(['nickname', 'uuid']);

        foreach ($sourceUsers as $sourceUser) {
            $uuid = $this->normalizeUuid((string) $sourceUser->uuid);

            if ($uuid !== null) {
                $uuidsByName[mb_strtolower((string) $sourceUser->name)][] = $uuid;
            }
        }

        foreach ($sourceNicknames as $sourceNickname) {
            $uuid = $this->normalizeUuid((string) $sourceNickname->uuid);

            if ($uuid !== null) {
                $uuidsByName[mb_strtolower((string) $sourceNickname->nickname)][] = $uuid;
            }
        }

        $candidateUuids = collect($uuidsByName)
            ->flatten()
            ->unique()
            ->values()
            ->all();
        $playerIds = $this->playerIdsForUuids($target, $candidateUuids);
        $playerIdsByName = [];

        foreach ($uuidsByName as $name => $uuids) {
            $uniqueUuids = array_values(array_unique($uuids));

            if (count($uniqueUuids) === 1 && isset($playerIds[$uniqueUuids[0]])) {
                $playerIdsByName[$name] = $playerIds[$uniqueUuids[0]];
            }
        }

        return $playerIdsByName;
    }

    private function importPlayerTotals(Connection $source, Connection $target, int $chunkSize, ?ProgressBar $progressBar): void
    {
        $source->table('plan_users')
            ->select(['id', 'uuid'])
            ->orderBy('id')
            ->chunkById($chunkSize, function (Collection $users) use ($source, $target, $progressBar): void {
                $usersById = $users
                    ->mapWithKeys(fn (object $user): array => [$user->id => $this->normalizeUuid((string) $user->uuid)]);
                $sourceIds = $users->map(fn (object $user): string => (string) $user->id)->all();
                $importedIds = $this->alreadyImported('plan_user_stats', $sourceIds);
                $pendingUsers = $users->filter(fn (object $user): bool => ! in_array((string) $user->id, $importedIds, true));

                if ($pendingUsers->isEmpty()) {
                    $this->counts['already_imported'] += $users->count();
                    $progressBar?->advance($users->count());

                    return;
                }

                $pendingIds = $pendingUsers->pluck('id')->all();
                $validSessionTotals = $source->table('plan_sessions')
                    ->select('user_id')
                    ->selectRaw('COUNT(*) AS session_count')
                    ->selectRaw('SUM(session_end - session_start) AS play_milliseconds')
                    ->selectRaw('SUM(afk_time) AS afk_milliseconds')
                    ->selectRaw('SUM(deaths) AS deaths')
                    ->selectRaw('SUM(mob_kills) AS mob_kills')
                    ->whereIn('user_id', $pendingIds)
                    ->whereRaw('session_end >= session_start')
                    ->where('afk_time', '>=', 0)
                    ->where('deaths', '>=', 0)
                    ->where('mob_kills', '>=', 0)
                    ->groupBy('user_id')
                    ->get()
                    ->keyBy('user_id');
                $sourceUuids = $pendingUsers
                    ->map(fn (object $user): string => (string) $user->uuid)
                    ->unique()
                    ->values()
                    ->all();
                $killTotals = $source->table('plan_kills')
                    ->select('killer_uuid')
                    ->selectRaw('COUNT(*) AS kill_count')
                    ->whereIn('killer_uuid', $sourceUuids)
                    ->whereBetween('date', [0, self::MAX_TIMESTAMP_MILLISECONDS])
                    ->groupBy('killer_uuid')
                    ->get()
                    ->mapWithKeys(fn (object $row): array => [
                        $this->normalizeUuid((string) $row->killer_uuid) => (int) $row->kill_count,
                    ]);
                $playerIds = $this->playerIdsForUuids(
                    $target,
                    $usersById->filter()->unique()->values()->all(),
                );
                $targetPlayers = $target->table('players')
                    ->whereIn('id', array_values($playerIds))
                    ->get(['id', 'sessions', 'play_time', 'afk_time', 'deaths', 'mob_kills', 'player_kills'])
                    ->keyBy('id');

                foreach ($pendingUsers as $user) {
                    $uuid = $usersById->get($user->id);
                    $playerId = $uuid === null ? null : ($playerIds[$uuid] ?? null);

                    if ($playerId === null) {
                        $this->counts['unmatched_records']++;

                        continue;
                    }

                    $sessionTotals = $validSessionTotals->get($user->id);
                    $additions = [
                        'sessions' => (int) ($sessionTotals->session_count ?? 0),
                        'play_time' => intdiv((int) ($sessionTotals->play_milliseconds ?? 0), 1000),
                        'afk_time' => intdiv((int) ($sessionTotals->afk_milliseconds ?? 0), 1000),
                        'deaths' => (int) ($sessionTotals->deaths ?? 0),
                        'mob_kills' => (int) ($sessionTotals->mob_kills ?? 0),
                        'player_kills' => (int) ($killTotals->get($uuid) ?? 0),
                    ];
                    $existing = $targetPlayers->get($playerId);

                    if ($existing === null) {
                        $this->counts['unmatched_records']++;

                        continue;
                    }

                    foreach ($additions as $column => $addition) {
                        $limit = in_array($column, ['deaths', 'mob_kills', 'player_kills'], true)
                            ? 4294967295
                            : 2147483647;

                        if ((int) $existing->{$column} + $addition > $limit) {
                            throw new RuntimeException("Imported Plan total exceeds the [{$column}] column limit for player [{$uuid}].");
                        }
                    }

                    $target->transaction(function () use ($target, $playerId, $additions, $uuid): void {
                        $current = $target->table('players')
                            ->where('id', $playerId)
                            ->lockForUpdate()
                            ->first(['sessions', 'play_time', 'afk_time', 'deaths', 'mob_kills', 'player_kills']);
                        $updated = [];

                        foreach ($additions as $column => $addition) {
                            $updated[$column] = (int) $current->{$column} + $addition;
                        }

                        $target->table('players')->where('id', $playerId)->update($updated + [
                            'updated_at' => now(),
                        ]);
                        foreach ($additions as $column => $addition) {
                            $limit = in_array($column, ['deaths', 'mob_kills', 'player_kills'], true)
                                ? 4294967295
                                : 2147483647;

                            if ((int) $current->{$column} + $addition > $limit) {
                                throw new RuntimeException("Imported Plan total exceeds the [{$column}] column limit for player [{$uuid}].");
                            }
                        }

                    });

                    $this->markImported([
                        $this->marker('plan_user_stats', (string) $user->id),
                    ]);
                    $this->counts['player_totals_imported']++;
                }

                $progressBar?->advance($users->count());
            }, 'id');
    }

    /**
     * @param  array<int, string|null>  $uuids
     * @return array<string, int>
     */
    private function playerIdsForUuids(Connection $target, array $uuids): array
    {
        $uuids = array_values(array_unique(array_filter($uuids)));

        if ($uuids === []) {
            return [];
        }

        return $target->table('players')
            ->whereIn('uuid', $uuids)
            ->pluck('id', 'uuid')
            ->mapWithKeys(fn (int $id, string $uuid): array => [strtolower($uuid) => $id])
            ->all();
    }

    /**
     * @param  array<int, string>  $sourceIds
     * @return array<int, string>
     */
    private function alreadyImported(string $sourceTable, array $sourceIds): array
    {
        if ($sourceIds === []) {
            return [];
        }

        $cacheKeys = array_map(
            fn (string $sourceId): string => $this->marker($sourceTable, $sourceId),
            $sourceIds,
        );
        $cachedMarkers = Cache::many($cacheKeys);

        return array_values(array_filter(
            $sourceIds,
            fn (string $sourceId): bool => ($cachedMarkers[$this->marker($sourceTable, $sourceId)] ?? null) !== null,
        ));
    }

    /**
     * @param  array<int, array<string, mixed>>  $records
     * @param  array<int, string>  $markers
     */
    private function insertRecords(Connection $target, string $targetTable, array $records, array $markers): void
    {
        if ($records === []) {
            return;
        }

        $target->transaction(function () use ($target, $targetTable, $records): void {
            $target->table($targetTable)->insert($records);
        });

        $this->markImported($markers);
    }

    private function markImported(array $markers): void
    {
        if ($markers === []) {
            return;
        }

        if (! Cache::putMany(
            array_fill_keys($markers, true),
            now()->addDays(self::IMPORT_MARKER_TTL_DAYS),
        )) {
            throw new RuntimeException('Unable to cache Plan import markers.');
        }
    }

    private function marker(string $sourceTable, string $sourceId): string
    {
        return "plan-import:{$sourceTable}:{$sourceId}";
    }

    private function normalizeUuid(string $uuid): ?string
    {
        $parsed = MinecraftUUID::tryParse($uuid);

        return $parsed === null ? null : strtolower($parsed->trimmed());
    }

    private function timestamp(int $milliseconds): ?string
    {
        if ($milliseconds < 0 || $milliseconds > self::MAX_TIMESTAMP_MILLISECONDS) {
            return null;
        }

        return Carbon::createFromTimestampMs($milliseconds, 'UTC')->toDateTimeString();
    }
}
