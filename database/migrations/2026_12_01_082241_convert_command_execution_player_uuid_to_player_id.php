<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('command_executions', function (Blueprint $table) {
            $table->foreignId('player_id')->nullable();
        });

        DB::table('command_executions')
            ->select(['id', 'player_uuid'])
            ->whereNotNull('player_uuid')
            ->orderBy('id')
            ->chunkById(500, function ($executions): void {
                $playerIdsByUuid = DB::table('players')
                    ->whereIn('uuid', $executions->pluck('player_uuid')->unique())
                    ->pluck('id', 'uuid');

                $executions->groupBy('player_uuid')->each(function ($executionsForPlayer, string $playerUuid) use ($playerIdsByUuid): void {
                    $playerId = $playerIdsByUuid->get($playerUuid);

                    if ($playerId !== null) {
                        DB::table('command_executions')
                            ->whereIn('id', $executionsForPlayer->pluck('id'))
                            ->update(['player_id' => $playerId]);
                    }
                });
            });

        Schema::table('command_executions', function (Blueprint $table) {
            $table->dropIndex(['player_uuid', 'created_at']);
            $table->dropColumn('player_uuid');
            $table->index(['player_id', 'created_at']);
            $table->foreign('player_id')
                ->references('id')
                ->on('players')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('command_executions', function (Blueprint $table) {
            $table->string('player_uuid', 36)->nullable();
        });

        DB::table('command_executions')
            ->select(['id', 'player_id'])
            ->whereNotNull('player_id')
            ->orderBy('id')
            ->chunkById(500, function ($executions): void {
                $playerUuidsById = DB::table('players')
                    ->whereIn('id', $executions->pluck('player_id')->unique())
                    ->pluck('uuid', 'id');

                $executions->groupBy('player_id')->each(function ($executionsForPlayer, int $playerId) use ($playerUuidsById): void {
                    $playerUuid = $playerUuidsById->get($playerId);

                    if ($playerUuid !== null) {
                        DB::table('command_executions')
                            ->whereIn('id', $executionsForPlayer->pluck('id'))
                            ->update(['player_uuid' => $playerUuid]);
                    }
                });
            });

        Schema::table('command_executions', function (Blueprint $table) {
            $table->dropForeign(['player_id']);
            $table->dropIndex(['player_id', 'created_at']);
            $table->dropColumn('player_id');
            $table->index(['player_uuid', 'created_at']);
        });
    }
};
