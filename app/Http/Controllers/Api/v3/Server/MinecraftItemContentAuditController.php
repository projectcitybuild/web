<?php

namespace App\Http\Controllers\Api\v3\Server;

use App\Domains\ItemContentModeration\Data\ItemContentScanStatus;
use App\Domains\ItemContentModeration\Services\ItemContentModerationOutboxDispatcher;
use App\Domains\ServerEvents\Services\ServerEventIdempotency;
use App\Http\Middleware\RequireServerToken;
use App\Http\Requests\Api\v3\Server\StoreItemContentAuditRequest;
use App\Models\ItemContentAudit;
use App\Models\ItemContentVersion;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class MinecraftItemContentAuditController
{
    public function __construct(
        private readonly ServerEventIdempotency $idempotency,
    ) {}

    public function store(StoreItemContentAuditRequest $request): JsonResponse
    {
        $eventId = $request->validated('event_id');
        $validated = $request->validated();
        $validated['content'] = $request->rawContent();
        $validated['metadata'] = $request->rawMetadata();
        $explicitTextFields = $request->rawTextFields();
        $textFields = $explicitTextFields ?? $this->legacyTextFields(
            $validated['content_type'],
            $validated['content'],
            $validated['metadata'],
        );
        $validated['text_fields'] = $textFields;
        $player = $validated['player'];
        $serverId = (int) $request->attributes->get(RequireServerToken::SERVER_ID_ATTRIBUTE);
        $auditId = (string) Str::uuid();
        ksort($textFields, SORT_STRING);
        $contentHash = hash(
            'sha256',
            json_encode($textFields, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        );
        $occurredAt = $this->parseOccurredAt($validated['occurred_at']);

        $result = DB::transaction(function () use (
            $serverId,
            $eventId,
            $validated,
            $textFields,
            $player,
            $auditId,
            $contentHash,
            $occurredAt,
        ): array {
            $duplicate = $this->idempotency->reserve(
                serverId: $serverId,
                eventType: 'minecraft.item_content_audit',
                eventId: $eventId,
                payload: $validated,
                processingPayload: ['audit_id' => $auditId],
            );

            if ($duplicate !== null) {
                return ['duplicate' => $duplicate];
            }

            $receivedAt = CarbonImmutable::now();
            DB::table('item_content_versions')->insertOrIgnore([
                'id' => (string) Str::uuid(),
                'server_id' => $serverId,
                'content_hash' => $contentHash,
                'content_type' => $validated['content_type'],
                'content' => $validated['content'],
                'content_fields' => json_encode(
                    $textFields,
                    JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
                ),
                'created_at' => $receivedAt,
                'last_seen_at' => $receivedAt,
                'occurrence_count' => 0,
                'scan_status' => ItemContentScanStatus::PENDING->value,
                'findings' => '[]',
                'severity' => null,
                'content_expires_at' => null,
                'body_expired_at' => null,
                'updated_at' => $receivedAt,
            ]);

            $version = ItemContentVersion::query()
                ->where('server_id', $serverId)
                ->where('content_hash', $contentHash)
                ->where('content_type', $validated['content_type'])
                ->lockForUpdate()
                ->firstOrFail();

            $version->forceFill([
                'content' => $version->content ?? $validated['content'],
                'content_fields' => $version->content_fields ?? $textFields,
                'last_seen_at' => $receivedAt,
                'occurrence_count' => $version->occurrence_count + 1,
                'content_expires_at' => $this->contentExpiry($version->scan_status, $receivedAt),
                'body_expired_at' => null,
            ])->save();

            ItemContentAudit::query()->create([
                'id' => $auditId,
                'server_id' => $serverId,
                'event_id' => $eventId,
                'occurred_at' => $occurredAt,
                'player_uuid' => $player['uuid'],
                'player_name' => $player['name'],
                'content_version_id' => $version->id,
                'object_type' => $validated['content_type'],
                'metadata' => $validated['metadata'],
            ]);

            DB::table('item_content_audits')
                ->where('id', $auditId)
                ->update(['moderation_status' => ItemContentScanStatus::PENDING->value]);

            DB::table('item_content_moderation_outbox')->insert([
                'audit_id' => $auditId,
                'status' => 'pending',
                'attempt_count' => 0,
                'next_attempt_at' => $receivedAt,
                'created_at' => $receivedAt,
                'updated_at' => $receivedAt,
            ]);

            return ['duplicate' => null];
        });

        if ($result['duplicate'] instanceof JsonResponse) {
            return $result['duplicate'];
        }

        app(ItemContentModerationOutboxDispatcher::class)->dispatchDue();

        return response()->json(['status' => 'accepted'], JsonResponse::HTTP_ACCEPTED);
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, string>
     */
    private function legacyTextFields(string $contentType, string $content, array $metadata): array
    {
        return match ($contentType) {
            'sign' => collect(explode("\n", $content))
                ->mapWithKeys(fn (string $line, int $index): array => ["sign.lines[{$index}]" => $line])
                ->all(),
            'book' => [
                ...collect(explode("\n", $content))
                    ->mapWithKeys(fn (string $page, int $index): array => ["book.pages[{$index}]" => $page])
                    ->all(),
                ...array_filter([
                    'book.title' => $metadata['title'] ?? null,
                    'book.author' => $metadata['author'] ?? null,
                ], fn (mixed $value): bool => is_string($value)),
            ],
            default => ['item.custom_name' => $content],
        };
    }

    private function contentExpiry(ItemContentScanStatus $status, CarbonImmutable $lastSeenAt): ?CarbonImmutable
    {
        $retentionKey = match ($status) {
            ItemContentScanStatus::CLEAN => 'clean_content_days',
            ItemContentScanStatus::FLAGGED => 'flagged_content_days',
            default => null,
        };

        if ($retentionKey === null) {
            return null;
        }

        return $lastSeenAt->addDays(max(0, (int) config(
            "item_content_moderation.retention.{$retentionKey}",
            $status === ItemContentScanStatus::FLAGGED ? 180 : 14,
        )));
    }

    private function parseOccurredAt(string $timestamp): CarbonImmutable
    {
        $microsecondPrecision = preg_replace(
            '/\.(\d{6})\d{1,3}(Z|\+00:00)$/',
            '.$1$2',
            $timestamp,
        ) ?? $timestamp;

        return CarbonImmutable::parse($microsecondPrecision)->utc();
    }
}
