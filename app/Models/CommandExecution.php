<?php

namespace App\Models;

use App\Core\Utilities\Traits\HasStaticTable;
use App\Domains\Commands\Data\CommandActorType;
use App\Domains\Commands\Data\CommandExecutionOutcome;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids as HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class CommandExecution extends Model
{
    use HasStaticTable;
    use HasUuids;

    protected $table = 'command_executions';
    protected $fillable = [
        'id',
        'player_id',
        'elevation_id',
        'world_uuid',
        'actor_type',
        'command_root',
        'command_input',
        'x',
        'y',
        'z',
        'pitch',
        'yaw',
        'was_op',
        'outcome',
        'created_at',
    ];
    protected $casts = [
        'actor_type' => CommandActorType::class,
        'x' => 'float',
        'y' => 'float',
        'z' => 'float',
        'pitch' => 'float',
        'yaw' => 'float',
        'was_op' => 'boolean',
        'outcome' => CommandExecutionOutcome::class,
        'created_at' => 'datetime',
    ];
    public $timestamps = false;

    public function elevation(): BelongsTo
    {
        return $this->belongsTo(PlayerOpElevation::class, 'elevation_id');
    }

    public function player(): BelongsTo
    {
        return $this->belongsTo(
            related: MinecraftPlayer::class,
            foreignKey: 'player_id',
        );
    }

    public function scopeDuringElevation(Builder $query): Builder
    {
        return $query->whereNotNull('elevation_id');
    }

    public function scopeOutsideElevation(Builder $query): Builder
    {
        return $query->whereNull('elevation_id');
    }
}
