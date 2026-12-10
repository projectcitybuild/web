<?php

namespace App\Models;

use App\Core\Domains\Auditing\AuditAttributes;
use App\Core\Domains\Auditing\Contracts\LinkableAuditModel;
use App\Core\Domains\MinecraftUUID\Data\MinecraftUUID;
use App\Core\Utilities\Traits\HasStaticTable;
use App\Domains\Players\Data\MoveMode;
use App\Domains\Players\Data\TeleportMode;
use App\Domains\Players\Events\PlayerCreatedEvent;
use App\Http\Routes\RoutesWebAdmin;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

final class MinecraftPlayer extends Model implements AuditableContract, LinkableAuditModel
{
    use Auditable;
    use HasFactory;
    use HasStaticTable;
    use Notifiable;

    protected $table = 'players';
    protected $auditInclude = [
        'account_id',
        'connection_flagged',
    ];
    protected $fillable = [
        'uuid',
        'alias',
        'nickname',
        'muted',
        'walk_speed',
        'fly_speed',
        'teleport_mode',
        'move_mode',
        'last_location_world_uuid',
        'last_location_x',
        'last_location_y',
        'last_location_z',
        'last_location_pitch',
        'last_location_yaw',
        'sessions',
        'play_time',
        'afk_time',
        'deaths',
        'mob_kills',
        'player_kills',
        'blocks_placed',
        'blocks_destroyed',
        'blocks_travelled',
        'connection_flagged',
        'account_id',
        'last_seen_at',
        'last_connected_at',
        'created_at',
        'updated_at',
    ];
    protected $casts = [
        'connection_flagged' => 'boolean',
        'last_seen_at' => 'datetime',
        'last_connected_at' => 'datetime',
        'deaths' => 'integer',
        'mob_kills' => 'integer',
        'player_kills' => 'integer',
        'teleport_mode' => TeleportMode::class,
        'move_mode' => MoveMode::class,
        'last_location_x' => 'float',
        'last_location_y' => 'float',
        'last_location_z' => 'float',
        'last_location_pitch' => 'float',
        'last_location_yaw' => 'float',
    ];
    protected $dispatchesEvents = [
        'created' => PlayerCreatedEvent::class,
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(
            related: Account::class,
            foreignKey: 'account_id',
        );
    }

    public function gamePlayerBans(): HasMany
    {
        return $this->hasMany(
            related: GamePlayerBan::class,
            foreignKey: 'banned_player_id',
        );
    }

    public function warnings(): HasMany
    {
        return $this->hasMany(
            related: PlayerWarning::class,
            foreignKey: 'warned_player_id',
        );
    }

    public function ips(): HasMany
    {
        return $this->hasMany(
            related: MinecraftPlayerIp::class,
            foreignKey: 'player_id',
        );
    }

    public function homes(): HasMany
    {
        return $this->hasMany(
            related: MinecraftHome::class,
            foreignKey: 'player_id',
        );
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(
            related: MinecraftPlayerSession::class,
            foreignKey: 'player_id',
        );
    }

    public function killsAsAttacker(): HasMany
    {
        return $this->hasMany(
            related: MinecraftPlayerKill::class,
            foreignKey: 'player_id',
        );
    }

    public function killsAsVictim(): HasMany
    {
        return $this->hasMany(
            related: MinecraftPlayerKill::class,
            foreignKey: 'victim_player_id',
        );
    }

    public function nicknameChanges(): HasMany
    {
        return $this->hasMany(
            related: MinecraftPlayerNicknameChange::class,
            foreignKey: 'player_id',
        );
    }

    public function worldTimes(): HasMany
    {
        return $this->hasMany(
            related: MinecraftPlayerWorldTime::class,
            foreignKey: 'player_id',
        );
    }

    public function votes(): HasMany
    {
        return $this->hasMany(
            related: MinecraftVote::class,
            foreignKey: 'player_id',
        );
    }

    public function latestSession(): HasOne
    {
        return $this->sessions()->one()->latestOfMany('starts_at');
    }

    public function sentMail(): HasMany
    {
        return $this->hasMany(
            related: PlayerMail::class,
            foreignKey: 'sender_player_id',
        );
    }

    public function mailRecipients(): HasMany
    {
        return $this->hasMany(
            related: PlayerMailRecipient::class,
            foreignKey: 'player_id',
        );
    }

    public function banAppeals()
    {
        // We have to do this because game bans are a polymorphic relationship, but this is just what
        // HasManyThrough does internally anyway..
        return BanAppeal::whereIn('game_ban_id', $this->gamePlayerBans()->pluck('id'));
    }

    public static function firstOrCreate(MinecraftUUID $uuid, ?string $alias = null): self
    {
        $existing = self::whereUuid($uuid)->first();
        if ($existing === null) {
            Log::info('Player not found. Creating new player', ['uuid' => $uuid->full(), 'alias' => $alias]);
            return self::create([
                'uuid' => $uuid->trimmed(),
                'alias' => $alias,
                'connection_flagged' => false,
            ]);
        }
        if (! empty($alias) && $existing->alias !== $alias) {
            Log::info('Updating playing alias', ['prev_alias' => $existing->alias, 'new_alias' => $alias]);
            $existing->alias = $alias;
            $existing->save();
        }
        return $existing;
    }

    public function scopeWhereUuid(Builder $query, MinecraftUUID $uuid)
    {
        $query->where('uuid', $uuid->trimmed());
    }

    public function auditAttributeConfig(): AuditAttributes
    {
        return AuditAttributes::build()
            ->addRelationship('account_id', Account::class);
    }

    public function getActivitySubjectLink(): ?string
    {
        return route(RoutesWebAdmin::MANAGE_PLAYERS_SHOW, $this);
    }

    public function getActivitySubjectName(): ?string
    {
        return $this->alias ?? Str::limit($this->uuid, 10);
    }
}
