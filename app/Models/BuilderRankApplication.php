<?php

namespace App\Models;

use App\Core\Domains\Auditing\Contracts\LinkableAuditModel;
use App\Core\Utilities\Traits\HasStaticTable;
use App\Domains\BuilderRankApplications\Data\ApplicationStatus;
use App\Http\Routes\RoutesWebAdmin;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Notifications\Notifiable;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

final class BuilderRankApplication extends Model implements AuditableContract, LinkableAuditModel
{
    use Auditable;
    use HasFactory;
    use HasStaticTable;
    use Notifiable;

    protected $table = 'builder_rank_applications';
    protected $auditEvents = ['created'];
    protected $auditInclude = [
        'account_id',
        'minecraft_alias',
        'current_builder_rank',
        'build_location',
        'build_description',
        'additional_notes',
        'status',
    ];
    protected $fillable = [
        'account_id',
        'minecraft_alias',
        'current_builder_rank',
        'build_location',
        'build_description',
        'additional_notes',
        'status',
        'denied_reason',
        'closed_at',
        'next_reminder_at',
        'created_at',
        'updated_at',
    ];
    public $timestamps = [
        'closed_at',
        'next_reminder_at',
        'created_at',
        'updated_at',
    ];
    protected $casts = [
        'status' => ApplicationStatus::class,
        'closed_at' => 'datetime',
        'next_reminder_at' => 'datetime',
    ];

    public function routeNotificationForMail($notification)
    {
        return $this->account->email;
    }

    public function routeNotificationForDiscord(): string
    {
        return config('discord.webhook_architect_forum_channel');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(
            related: Account::class,
            foreignKey: 'account_id',
        );
    }

    public function isReviewed(): bool
    {
        return $this->status == ApplicationStatus::DENIED
            || $this->status == ApplicationStatus::APPROVED;
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', ApplicationStatus::PENDING);
    }

    public function getActivitySubjectLink(): ?string
    {
        return route(RoutesWebAdmin::REVIEW_BUILDER_RANKS_SHOW, $this);
    }

    public function getActivitySubjectName(): ?string
    {
        return "Builder Application {$this->id}";
    }
}
