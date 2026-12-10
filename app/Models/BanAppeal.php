<?php

namespace App\Models;

use App\Core\Domains\Auditing\Contracts\LinkableAuditModel;
use App\Core\Utilities\Traits\HasStaticTable;
use App\Domains\BanAppeals\Data\BanAppealStatus;
use App\Http\Routes\RoutesWebAdmin;
use App\Http\Routes\RoutesWebFront;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\URL;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class BanAppeal extends Model implements AuditableContract, LinkableAuditModel
{
    use Auditable;
    use HasFactory;
    use HasStaticTable;
    use Notifiable;

    protected $casts = [
        'status' => BanAppealStatus::class,
        'decided_at' => 'datetime',
    ];
    protected $auditEvents = ['created'];
    protected $auditInclude = [
        'game_ban_id',
        'account_id',
        'email',
        'minecraft_uuid',
        'date_of_ban',
        'ban_reason',
        'unban_reason',
        'status',
    ];
    protected $fillable = [
        'game_ban_id',
        'account_id',
        'email',
        'minecraft_uuid',
        'date_of_ban',
        'ban_reason',
        'unban_reason',
        'status',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(
            related: Account::class,
            foreignKey: 'account_id',
        );
    }

    public function gamePlayerBan(): BelongsTo
    {
        return $this->belongsTo(
            related: GamePlayerBan::class,
            foreignKey: 'game_ban_id',
        );
    }

    public function deciderPlayer(): BelongsTo
    {
        return $this->belongsTo(
            related: MinecraftPlayer::class,
            foreignKey: 'decider_player_minecraft_id',
        );
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', BanAppealStatus::PENDING);
    }

    public function scopeResolved(Builder $query): Builder
    {
        return $query->whereNot('status', BanAppealStatus::PENDING);
    }

    public function routeNotificationForMail($notification)
    {
        return $this->email;
    }

    public function routeNotificationForDiscord(): string
    {
        return config('discord.webhook_ban_appeal_channel');
    }

    public function showLink(): string
    {
        return $this->is_account_verified
            ? route(RoutesWebFront::FRONT_APPEAL_SHOW, $this)
            : URL::signedRoute(RoutesWebFront::FRONT_APPEAL_SHOW, ['banAppeal' => $this]);
    }

    public function getDecisionTempbanDuration()
    {
        if ($this->status != BanAppealStatus::ACCEPTED_TEMPBAN) {
            return null;
        }

        return $this->gamePlayerBan->expires_at->diffForHumans($this->decided_at, CarbonInterface::DIFF_ABSOLUTE);
    }

    public function getActivitySubjectLink(): ?string
    {
        return route(RoutesWebAdmin::REVIEW_BAN_APPEALS_SHOW, ['banAppeal' => $this]);
    }

    public function getActivitySubjectName(): ?string
    {
        return "Ban Appeal {$this->id}";
    }
}
