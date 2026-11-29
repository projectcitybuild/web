<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

#[Signature('plan:setup {--skip-database-create : Create tables in the existing plan database only}')]
#[Description('Create a temporary database and schema for importing Plan data')]
final class CreatePlanImportDatabase extends Command
{
    public function handle(): int
    {
        $databaseName = (string) config('database.connections.plan_import.database');

        if (preg_match('/\A[a-zA-Z0-9_]{1,64}\z/', $databaseName) !== 1) {
            $this->error('The Plan database name may contain only letters, numbers, and underscores (up to 64 characters).');

            return self::FAILURE;
        }

        $sourceConfig = config('database.connections.plan_import');

        if (! is_array($sourceConfig)) {
            $this->error('The [plan_import] database connection is not configured.');

            return self::FAILURE;
        }

        if (blank($sourceConfig['username'] ?? null)) {
            $this->error('Set DB_USERNAME to a MariaDB user with access to the Plan import database.');

            return self::FAILURE;
        }

        $targetConfig = config('database.connections.'.DB::getDefaultConnection(), []);

        if (
            $databaseName === ($targetConfig['database'] ?? null)
            && ($sourceConfig['host'] ?? null) === ($targetConfig['host'] ?? null)
            && (string) ($sourceConfig['port'] ?? '') === (string) ($targetConfig['port'] ?? '')
        ) {
            $this->error('The Plan import database must be separate from the application database.');

            return self::FAILURE;
        }

        $statements = $this->orderedCreateStatements();

        if (! $this->option('skip-database-create')) {
            $serverConfig = $sourceConfig;
            $serverConfig['url'] = null;
            $serverConfig['database'] = 'mysql';
            config(['database.connections.plan_import_server' => $serverConfig]);
            DB::purge('plan_import_server');

            DB::connection('plan_import_server')->statement(
                "CREATE DATABASE IF NOT EXISTS `{$databaseName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci",
            );
        }

        $sourceConfig['url'] = null;
        $sourceConfig['database'] = $databaseName;
        config(['database.connections.plan_import' => $sourceConfig]);
        DB::purge('plan_import');
        $connection = DB::connection('plan_import');

        foreach ($statements as $statement) {
            $connection->unprepared(preg_replace('/^CREATE TABLE /', 'CREATE TABLE IF NOT EXISTS ', $statement));
        }

        $this->info("Plan import database [{$databaseName}] is ready with ".count($statements).' tables.');

        return self::SUCCESS;
    }

    /**
     * @return array<string, string>
     */
    private function orderedCreateStatements(): array
    {
        $schemaSql = file_get_contents(database_path('schema/plan-import-schema.sql'));

        if ($schemaSql === false) {
            throw new RuntimeException('Unable to read the Plan import schema file.');
        }

        preg_match_all('/CREATE TABLE `(?<table>[^`]+)` \(.*?\) ENGINE=.*?;/s', $schemaSql, $matches, PREG_SET_ORDER);

        $pending = [];
        $dependencies = [];

        foreach ($matches as $match) {
            $table = $match['table'];
            $pending[$table] = $match[0];
            preg_match_all('/REFERENCES `([^`]+)`/', $match[0], $references);
            $dependencies[$table] = $references[1];
        }

        if ($pending === []) {
            throw new RuntimeException('No Plan table definitions were found.');
        }

        $ordered = [];

        while ($pending !== []) {
            $readyTables = [];

            foreach ($pending as $table => $statement) {
                if (array_diff($dependencies[$table], array_keys($ordered)) === []) {
                    $readyTables[] = $table;
                }
            }

            if ($readyTables === []) {
                throw new RuntimeException('The Plan schema has unresolved or cyclic foreign-key dependencies.');
            }

            foreach ($readyTables as $table) {
                $ordered[$table] = $pending[$table];
                unset($pending[$table]);
            }
        }

        return $ordered;
    }
}
