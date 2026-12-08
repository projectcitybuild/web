<?php

namespace App\Http\Data;

use App\Models\ItemContentVersion;
use App\Models\SecurityAlert;
use App\Models\SecurityAlertActivity;
use Illuminate\Database\Eloquent\Collection;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;

final class AdminSecurityAlertData extends Data
{
    /**
     * @param  array{uuid: ?string, name: ?string}|null  $player
     * @param  array<string, mixed>  $evidence
     * @param  array{id: int, name: string}|null  $assignee
     * @param  list<array{id: int, action: string, note: ?string, is_own: bool, actor: ?string, metadata: ?array<string, mixed>, created_at: string}>  $activities
     */
    public function __construct(
        public string $id,
        public string $event_id,
        public string $severity,
        public string $status,
        public string $type,
        public string $detector,
        public string $occurred_at,
        #[LiteralTypeScriptType('{ uuid: string | null; name: string | null } | null')]
        public ?array $player,
        public string $title,
        public string $description,
        public string $deduplication_key,
        #[LiteralTypeScriptType('Record<string, JsonValue>')]
        public array $evidence,
        public int $occurrence_count,
        public string $first_seen_at,
        public string $last_seen_at,
        public ?string $closed_at,
        public ?string $closed_by_name,
        public ?string $resolution_reason,
        #[LiteralTypeScriptType('{ id: number; name: string } | null')]
        public ?array $assignee,
        #[LiteralTypeScriptType('Array<{ id: number; action: string; note: string | null; is_own: boolean; actor: string | null; metadata: Record<string, JsonValue> | null; created_at: string }>')]
        public array $activities,
    ) {}

    /**
     * @param  Collection<int, SecurityAlertActivity>  $activities
     */
    public static function fromModel(SecurityAlert $alert, Collection $activities, int $viewerAccountId): self
    {
        $evidence = $alert->evidence;
        $contentVersionId = $evidence['content_version_id'] ?? null;
        if ($alert->type === 'minecraft.content_moderation' && is_string($contentVersionId)) {
            $contentVersion = ItemContentVersion::query()->find($contentVersionId);
            if ($contentVersion !== null) {
                $players = $contentVersion->audits()
                    ->select(['player_uuid', 'player_name'])
                    ->distinct()
                    ->orderBy('player_name')
                    ->limit(101)
                    ->get()
                    ->map(fn ($audit): array => [
                        'uuid' => $audit->player_uuid,
                        'name' => $audit->player_name,
                    ]);

                $evidence['item_content'] = [
                    'content_type' => $contentVersion->content_type->value,
                    'content_hash' => $contentVersion->content_hash,
                    'content' => $contentVersion->content,
                    'content_fields' => $contentVersion->content_fields ?? [],
                    'body_expired_at' => $contentVersion->body_expired_at?->toIso8601String(),
                    'occurrence_count' => $contentVersion->occurrence_count,
                    'players' => $players->take(100)->values()->all(),
                    'players_truncated' => $players->count() > 100,
                ];
            }
        }

        return new self(
            id: $alert->id,
            event_id: $alert->event_id,
            severity: $alert->severity->value,
            status: $alert->status->value,
            type: $alert->type,
            detector: $alert->detector,
            occurred_at: $alert->occurred_at->toIso8601String(),
            player: $alert->player_uuid !== null || $alert->player_name !== null
                ? [
                    'uuid' => $alert->player_uuid,
                    'name' => $alert->player_name,
                ]
                : null,
            title: $alert->title,
            description: $alert->description,
            deduplication_key: $alert->deduplication_key,
            evidence: $evidence,
            occurrence_count: $alert->occurrence_count,
            first_seen_at: $alert->first_seen_at->toIso8601String(),
            last_seen_at: $alert->last_seen_at->toIso8601String(),
            closed_at: $alert->closed_at?->toIso8601String(),
            closed_by_name: $alert->closedBy?->username,
            resolution_reason: $alert->resolution_reason?->value,
            assignee: $alert->assignee !== null
                ? [
                    'id' => $alert->assignee->id,
                    'name' => $alert->assignee->username,
                ]
                : null,
            activities: $activities
                ->map(fn ($activity): array => [
                    'id' => $activity->id,
                    'action' => $activity->action,
                    'note' => $activity->note,
                    'is_own' => $activity->action === 'note_added'
                        && $activity->account_id === $viewerAccountId,
                    'actor' => $activity->account?->username,
                    'metadata' => $activity->metadata,
                    'created_at' => $activity->created_at->toIso8601String(),
                ])
                ->values()
                ->all(),
        );
    }
}
