<?php

namespace App\Models;

use App\Core\Domains\Auditing\AuditAttributes;
use App\Core\Domains\Auditing\Contracts\LinkableAuditModel;
use App\Core\Utilities\Traits\HasStaticTable;
use App\Http\Routes\RoutesWebAdmin;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

final class PlayerWarning extends Model implements AuditableContract, LinkableAuditModel
{
    use Auditable;
    use HasFactory;
    use HasStaticTable;

    protected $table = 'player_warnings';
    protected $auditInclude = [
        'warned_player_id',
        'warner_player_id',
        'reason',
        'additional_info',
        'weight',
        'is_acknowledged',
        'created_at',
        'updated_at',
        'acknowledged_at',
    ];
    protected $auditTimestamps = true;
    protected $fillable = [
        'warned_player_id',
        'warner_player_id',
        'reason',
        'additional_info',
        'weight',
        'is_acknowledged',
        'created_at',
        'updated_at',
        'acknowledged_at',
    ];
    protected $casts = [
        'acknowledged_at' => 'datetime',
        'is_acknowledged' => 'boolean',
    ];

    public function warnedPlayer(): BelongsTo
    {
        return $this->belongsTo(
            related: MinecraftPlayer::class,
            foreignKey: 'warned_player_id',
        );
    }

    public function warnerPlayer(): BelongsTo
    {
        return $this->belongsTo(
            related: MinecraftPlayer::class,
            foreignKey: 'warner_player_id',
        );
    }

    public function getActivitySubjectLink(): ?string
    {
        return route(RoutesWebAdmin::MANAGE_WARNINGS_EDIT, $this);
    }

    public function getActivitySubjectName(): ?string
    {
        $player = $this->warnedPlayer->alias
            ?? $this->warnedPlayer->id.' player id';

        return "Warning for $player";
    }

    public function auditAttributeConfig(): AuditAttributes
    {
        return AuditAttributes::build()
            ->addBoolean('is_acknowledged')
            ->addMultiline('reason', 'additional_info')
            ->addRelationship('warned_player_id', MinecraftPlayer::class)
            ->addRelationship('warner_player_id', MinecraftPlayer::class)
            ->add(
                'weight',
                'created_at',
                'updated_at',
                'acknowledged_at',
            );
    }
}
