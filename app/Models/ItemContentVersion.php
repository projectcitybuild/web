<?php

namespace App\Models;

use App\Domains\ItemContentModeration\Data\ItemContentScanStatus;
use App\Domains\ItemContentModeration\Data\ItemContentType;
use App\Domains\SecurityAlerts\Data\SecurityAlertSeverity;
use Database\Factories\ItemContentVersionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

final class ItemContentVersion extends Model
{
    /** @use HasFactory<ItemContentVersionFactory> */
    use HasFactory;

    public $incrementing = false;
    protected $dateFormat = 'Y-m-d H:i:s.u';
    protected $keyType = 'string';
    protected $attributes = [
        'scan_status' => 'pending',
        'findings' => '[]',
        'occurrence_count' => 0,
    ];
    protected $fillable = [
        'id',
        'server_id',
        'content_hash',
        'content_type',
        'content',
        'content_fields',
        'created_at',
        'last_seen_at',
        'occurrence_count',
        'scan_status',
        'findings',
        'moderation_results',
        'severity',
        'content_expires_at',
        'body_expired_at',
        'updated_at',
    ];
    protected $casts = [
        'content_type' => ItemContentType::class,
        'scan_status' => ItemContentScanStatus::class,
        'findings' => 'array',
        'moderation_results' => 'array',
        'content_fields' => 'array',
        'severity' => SecurityAlertSeverity::class,
        'created_at' => 'immutable_datetime',
        'last_seen_at' => 'immutable_datetime',
        'content_expires_at' => 'immutable_datetime',
        'body_expired_at' => 'immutable_datetime',
        'occurrence_count' => 'integer',
        'updated_at' => 'immutable_datetime',
    ];

    public function audits(): HasMany
    {
        return $this->hasMany(ItemContentAudit::class, 'content_version_id');
    }

    protected static function booted(): void
    {
        self::updating(static function (self $version): void {
            $mutableFields = [
                'content',
                'content_fields',
                'last_seen_at',
                'occurrence_count',
                'scan_status',
                'findings',
                'moderation_results',
                'severity',
                'content_expires_at',
                'body_expired_at',
                'updated_at',
            ];
            if (array_diff(array_keys($version->getDirty()), $mutableFields) !== []) {
                throw new LogicException('Item content version identity is immutable.');
            }

            if ($version->content !== null && $version->content_fields === null) {
                if (
                    array_key_exists('content', $version->getDirty())
                    && ! hash_equals($version->content_hash, hash('sha256', $version->content))
                ) {
                    throw new LogicException('The content body does not match its stored fingerprint.');
                }
            } elseif ($version->content !== null && $version->content_fields !== null) {
                if (
                    array_key_exists('content', $version->getDirty())
                    && $version->getRawOriginal('content') !== null
                    && $version->content !== $version->getRawOriginal('content')
                ) {
                    throw new LogicException('The content body does not match its stored fingerprint.');
                }

                $fields = $version->content_fields;
                ksort($fields, SORT_STRING);
                $fieldsHash = hash(
                    'sha256',
                    json_encode($fields, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                );
                if (! hash_equals($version->content_hash, $fieldsHash)) {
                    throw new LogicException('The content body does not match its stored fingerprint.');
                }
            }

            $originalStatus = $version->getRawOriginal('scan_status');
            $scanResultFields = ['scan_status', 'findings', 'moderation_results', 'severity'];
            if (
                in_array($originalStatus, [
                    ItemContentScanStatus::CLEAN->value,
                    ItemContentScanStatus::FLAGGED->value,
                ], true)
                && array_intersect(array_keys($version->getDirty()), $scanResultFields) !== []
            ) {
                throw new LogicException('A completed item content scan result is immutable.');
            }
        });

        self::deleting(static function (): never {
            throw new LogicException('Item content versions are retained as audit evidence.');
        });
    }
}
