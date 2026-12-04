<?php

namespace App\Http\Data;

use App\Models\SecurityAlert;
use Spatie\LaravelData\Data;

final class AdminSecurityAlertListData extends Data
{
    public function __construct(
        public string $id,
        public string $severity,
        public string $status,
        public string $type,
        public ?string $player_name,
        public ?string $player_uuid,
        public string $first_seen_at,
        public string $last_seen_at,
        public int $occurrence_count,
        public ?int $assigned_to,
        public ?string $assignee_name,
    ) {}

    public static function fromModel(SecurityAlert $alert): self
    {
        return new self(
            id: $alert->id,
            severity: $alert->severity->value,
            status: $alert->status->value,
            type: $alert->type,
            player_name: $alert->player_name,
            player_uuid: $alert->player_uuid,
            first_seen_at: $alert->first_seen_at->toIso8601String(),
            last_seen_at: $alert->last_seen_at->toIso8601String(),
            occurrence_count: $alert->occurrence_count,
            assigned_to: $alert->assigned_to,
            assignee_name: $alert->assignee?->username,
        );
    }
}
