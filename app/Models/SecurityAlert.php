<?php

namespace App\Models;

use App\Domains\SecurityAlerts\Data\SecurityAlertResolutionReason;
use App\Domains\SecurityAlerts\Data\SecurityAlertSeverity;
use App\Domains\SecurityAlerts\Data\SecurityAlertStatus;
use Database\Factories\SecurityAlertFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Notifications\Notifiable;

final class SecurityAlert extends Model
{
    /** @use HasFactory<SecurityAlertFactory> */
    use HasFactory;

    use Notifiable;

    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = [
        'id',
        'server_id',
        'event_id',
        'type',
        'detector',
        'severity',
        'occurred_at',
        'player_uuid',
        'player_name',
        'title',
        'description',
        'deduplication_key',
        'active_deduplication_key',
        'evidence',
        'status',
        'assigned_to',
        'occurrence_count',
        'first_seen_at',
        'last_seen_at',
        'closed_at',
        'closed_by',
        'resolution_reason',
    ];
    protected $casts = [
        'severity' => SecurityAlertSeverity::class,
        'status' => SecurityAlertStatus::class,
        'resolution_reason' => SecurityAlertResolutionReason::class,
        'occurred_at' => 'immutable_datetime',
        'evidence' => 'array',
        'occurrence_count' => 'integer',
        'first_seen_at' => 'immutable_datetime',
        'last_seen_at' => 'immutable_datetime',
        'closed_at' => 'immutable_datetime',
    ];

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'assigned_to');
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'closed_by');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(SecurityAlertActivity::class);
    }

    public function routeNotificationForDiscord(): ?string
    {
        return config('discord.webhook_security_alert_channel');
    }
}
