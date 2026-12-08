<?php

namespace App\Http\Controllers\Admin\Auditing\ItemContentAudits;

use App\Domains\ItemContentModeration\Data\ItemContentScanStatus;
use App\Domains\ItemContentModeration\Data\ItemContentType;
use App\Domains\SecurityAlerts\Data\SecurityAlertSeverity;
use App\Http\Controllers\Admin\RendersAdminApp;
use App\Http\Controllers\WebController;
use App\Models\ItemContentAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Response;

final class ItemContentAuditController extends WebController
{
    use RendersAdminApp;

    public function index(Request $request): Response
    {
        $filters = array_map(
            fn (mixed $value): string => (string) ($value ?? ''),
            array_merge([
                'player' => '',
                'from' => '',
                'to' => '',
                'content_type' => '',
                'moderation_status' => '',
                'category' => '',
                'severity' => '',
                'content' => '',
            ], $request->validate([
                'player' => ['nullable', 'string', 'max:64'],
                'from' => ['nullable', 'date_format:Y-m-d'],
                'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
                'content_type' => ['nullable', Rule::enum(ItemContentType::class)],
                'moderation_status' => ['nullable', Rule::enum(ItemContentScanStatus::class)],
                'category' => ['nullable', 'string', 'max:64', 'regex:~\A[a-z0-9_./-]+\z~i'],
                'severity' => ['nullable', Rule::enum(SecurityAlertSeverity::class)],
                'content' => ['nullable', 'string', 'max:200'],
            ])),
        );

        $records = ItemContentAudit::query()
            ->join('item_content_versions as versions', 'versions.id', '=', 'item_content_audits.content_version_id')
            ->select('item_content_audits.*')
            ->whereNotNull('versions.content')
            ->when($filters['player'] !== '', function (Builder $query) use ($filters): void {
                $query->where(function (Builder $query) use ($filters): void {
                    $query->where('item_content_audits.player_uuid', $filters['player'])
                        ->orWhere('item_content_audits.player_name', 'like', '%'.$filters['player'].'%');
                });
            })
            ->when($filters['from'] !== '', fn (Builder $query) => $query->where(
                'item_content_audits.occurred_at',
                '>=',
                CarbonImmutable::parse($filters['from'])->startOfDay(),
            ))
            ->when($filters['to'] !== '', fn (Builder $query) => $query->where(
                'item_content_audits.occurred_at',
                '<=',
                CarbonImmutable::parse($filters['to'])->endOfDay(),
            ))
            ->when($filters['content_type'] !== '', fn (Builder $query) => $query->where(
                'item_content_audits.object_type',
                $filters['content_type'],
            ))
            ->when($filters['moderation_status'] !== '', fn (Builder $query) => $query->where(
                'item_content_audits.moderation_status',
                $filters['moderation_status'],
            ))
            ->when($filters['severity'] !== '', fn (Builder $query) => $query->where(
                'versions.severity',
                $filters['severity'],
            ))
            ->when($filters['category'] !== '', fn (Builder $query) => $query->where(
                DB::raw('CAST(versions.findings AS CHAR)'),
                'like',
                '%"category":"'.$filters['category'].'"%',
            ))
            ->when($filters['content'] !== '', function (Builder $query) use ($filters): void {
                $query->where(function (Builder $query) use ($filters): void {
                    $query->where('versions.content', 'like', '%'.$filters['content'].'%')
                        ->orWhereRaw('CAST(versions.content_fields AS CHAR) LIKE ?', ['%'.$filters['content'].'%']);
                });
            })
            ->with('contentVersion')
            ->orderByDesc('item_content_audits.occurred_at')
            ->orderByDesc('item_content_audits.id')
            ->paginate(30)
            ->withQueryString()
            ->through(fn (ItemContentAudit $audit): array => [
                'id' => $audit->id,
                'event_id' => $audit->event_id,
                'occurred_at' => $audit->occurred_at->toIso8601String(),
                'player' => [
                    'uuid' => $audit->player_uuid,
                    'name' => $audit->player_name,
                ],
                'content_type' => $audit->object_type,
                'moderation_status' => $audit->moderation_status->value,
                'severity' => $audit->contentVersion->severity?->value,
                'content_fields' => $this->contentFields($audit),
                'findings' => $audit->contentVersion->findings ?? [],
            ]);

        return $this->inertiaRender('ItemContentAudits/ItemContentAuditList', [
            'records' => $records,
            'filters' => $filters,
            'contentTypes' => array_map(
                fn (ItemContentType $type): string => $type->value,
                ItemContentType::cases(),
            ),
            'moderationStatuses' => array_map(
                fn (ItemContentScanStatus $status): string => $status->value,
                ItemContentScanStatus::cases(),
            ),
            'severities' => array_map(
                fn (SecurityAlertSeverity $severity): string => $severity->value,
                SecurityAlertSeverity::cases(),
            ),
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function contentFields(ItemContentAudit $audit): array
    {
        $version = $audit->contentVersion;
        if ($version->content_fields !== null) {
            return $version->content_fields;
        }

        return match ($version->content_type->value) {
            'sign' => collect(explode("\n", $version->content ?? ''))
                ->mapWithKeys(fn (string $line, int $index): array => ["sign.lines[{$index}]" => $line])
                ->all(),
            'book' => [
                ...collect(explode("\n", $version->content ?? ''))
                    ->mapWithKeys(fn (string $page, int $index): array => ["book.pages[{$index}]" => $page])
                    ->all(),
                ...array_filter([
                    'book.title' => $audit->metadata['title'] ?? null,
                    'book.author' => $audit->metadata['author'] ?? null,
                ], fn (mixed $value): bool => is_string($value)),
            ],
            default => ['item.custom_name' => $version->content ?? ''],
        };
    }
}
