<?php

namespace App\Models;

use App\Domains\ItemContentModeration\Data\ItemContentScanStatus;
use Database\Factories\ItemContentAuditFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

final class ItemContentAudit extends Model
{
    /** @use HasFactory<ItemContentAuditFactory> */
    use HasFactory;

    public $incrementing = false;
    protected $dateFormat = 'Y-m-d H:i:s.u';
    protected $keyType = 'string';
    protected $fillable = [
        'id',
        'server_id',
        'event_id',
        'occurred_at',
        'player_uuid',
        'player_name',
        'content_version_id',
        'object_type',
        'metadata',
        'moderation_status',
        'security_alert_id',
        'created_at',
        'updated_at',
    ];
    protected $casts = [
        'occurred_at' => 'immutable_datetime',
        'moderation_status' => ItemContentScanStatus::class,
        'created_at' => 'immutable_datetime',
        'updated_at' => 'immutable_datetime',
        'metadata' => 'array',
    ];

    public function contentVersion(): BelongsTo
    {
        return $this->belongsTo(ItemContentVersion::class, 'content_version_id');
    }

    public function securityAlert(): BelongsTo
    {
        return $this->belongsTo(SecurityAlert::class);
    }

    protected static function booted(): void
    {
        self::updating(static function (self $audit): void {
            $mutableFields = ['security_alert_id', 'moderation_status', 'updated_at'];
            if (array_diff(array_keys($audit->getDirty()), $mutableFields) !== []) {
                throw new LogicException('Original item content audit data is immutable.');
            }
        });

        self::deleting(static function (): never {
            throw new LogicException('Item content audit records are append-only.');
        });
    }
}
