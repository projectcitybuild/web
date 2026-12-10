<?php

namespace App\Http\Controllers\Admin\Review\SecurityAlerts;

use App\Domains\Permissions\AuthorizesPermissions;
use App\Domains\Permissions\WebReviewPermission;
use App\Domains\SecurityAlerts\Data\SecurityAlertResolutionReason;
use App\Domains\SecurityAlerts\Data\SecurityAlertSeverity;
use App\Domains\SecurityAlerts\Data\SecurityAlertStatus;
use App\Domains\SecurityAlerts\Notifications\SecurityAlertResolvedNotification;
use App\Http\Controllers\Admin\RendersAdminApp;
use App\Http\Controllers\WebController;
use App\Http\Data\AdminSecurityAlertData;
use App\Http\Data\AdminSecurityAlertListData;
use App\Http\Routes\RoutesWebAdmin;
use App\Models\Account;
use App\Models\Audit;
use App\Models\MinecraftPlayer;
use App\Models\SecurityAlert;
use App\Models\SecurityAlertActivity;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Response;

final class SecurityAlertController extends WebController
{
    use AuthorizesPermissions;
    use RendersAdminApp;

    public function index(Request $request): Response
    {
        $this->requires(WebReviewPermission::SECURITY_ALERTS_VIEW);

        $filters = array_merge([
            'status' => '',
            'severity' => '',
            'type' => '',
            'player' => '',
            'assigned_to' => '',
        ], $request->validate([
            'status' => ['nullable', Rule::enum(SecurityAlertStatus::class)],
            'severity' => ['nullable', Rule::enum(SecurityAlertSeverity::class)],
            'type' => ['nullable', 'string', 'max:100'],
            'player' => ['nullable', 'string', 'max:64'],
            'assigned_to' => ['nullable', 'integer', 'min:1'],
        ]));
        $filters = array_map(fn ($value): string => (string) ($value ?? ''), $filters);

        $alerts = SecurityAlert::query()
            ->when($filters['status'] !== '', fn (Builder $query) => $query->where('status', $filters['status']))
            ->when($filters['severity'] !== '', fn (Builder $query) => $query->where('severity', $filters['severity']))
            ->when($filters['type'] !== '', fn (Builder $query) => $query->where('type', $filters['type']))
            ->when($filters['player'] !== '', function (Builder $query) use ($filters): void {
                $query->where(function (Builder $query) use ($filters): void {
                    $query->where('player_uuid', $filters['player'])
                        ->orWhere('player_name', 'like', '%'.$filters['player'].'%');
                });
            })
            ->when($filters['assigned_to'] !== '', fn (Builder $query) => $query->where('assigned_to', $filters['assigned_to']))
            ->with('assignee:id,username')
            ->orderByRaw('FIELD(status, ?, ?, ?) ', [
                SecurityAlertStatus::OPEN->value,
                SecurityAlertStatus::INVESTIGATING->value,
                SecurityAlertStatus::CLOSED->value,
            ])
            ->orderByDesc('last_seen_at')
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString()
            ->through(fn (SecurityAlert $alert): array => AdminSecurityAlertListData::fromModel($alert)->toArray());

        $staffOptions = Account::query()
            ->whereHas('roles', fn (Builder $query) => $query
                ->where('role_type', 'staff')
                ->orWhere('is_admin', true))
            ->orderBy('username')
            ->get(['id', 'username'])
            ->map(fn (Account $account): array => [
                'id' => $account->id,
                'name' => $account->username,
            ])
            ->all();

        return $this->inertiaRender('SecurityAlerts/SecurityAlertList', [
            'alerts' => $alerts,
            'filters' => $filters,
            'typeOptions' => SecurityAlert::query()->distinct()->orderBy('type')->pluck('type')->all(),
            'staffOptions' => $staffOptions,
        ]);
    }

    public function show(Request $request, SecurityAlert $securityAlert): Response
    {
        $this->requires(WebReviewPermission::SECURITY_ALERTS_VIEW);
        /** @var Account $account */
        $account = $request->user();

        $securityAlert->load(['assignee:id,username', 'closedBy:id,username']);
        $activities = $securityAlert->activities()
            ->with('account:id,username')
            ->latest()
            ->limit(100)
            ->get();

        return $this->inertiaRender('SecurityAlerts/SecurityAlertShow', [
            'alert' => AdminSecurityAlertData::fromModel($securityAlert, $activities, $account->id),
            'relatedAudits' => $this->relatedAudits($securityAlert),
            'canUpdate' => $this->can(WebReviewPermission::SECURITY_ALERTS_UPDATE),
        ]);
    }

    public function assignToSelf(Request $request, SecurityAlert $securityAlert): RedirectResponse
    {
        $this->requires(WebReviewPermission::SECURITY_ALERTS_UPDATE);
        /** @var Account $account */
        $account = $request->user();

        $this->recordAction($securityAlert, $account, 'assigned', function (SecurityAlert $alert) use ($account): ?array {
            if ($alert->assigned_to === $account->id) {
                return null;
            }

            $alert->assigned_to = $account->id;

            return ['assigned_to' => $account->id];
        });

        return $this->redirectToAlert($securityAlert, 'Alert assigned to you.');
    }

    public function unassign(Request $request, SecurityAlert $securityAlert): RedirectResponse
    {
        $this->requires(WebReviewPermission::SECURITY_ALERTS_UPDATE);
        /** @var Account $account */
        $account = $request->user();

        $this->recordAction($securityAlert, $account, 'unassigned', function (SecurityAlert $alert): ?array {
            if ($alert->assigned_to === null) {
                return null;
            }

            $previousAssignee = $alert->assigned_to;
            $alert->assigned_to = null;

            return ['previous_assignee_id' => $previousAssignee];
        });

        return $this->redirectToAlert($securityAlert, 'Alert unassigned.');
    }

    public function investigate(Request $request, SecurityAlert $securityAlert): RedirectResponse
    {
        $this->requires(WebReviewPermission::SECURITY_ALERTS_UPDATE);
        /** @var Account $account */
        $account = $request->user();

        $this->recordAction($securityAlert, $account, 'investigating', function (SecurityAlert $alert): ?array {
            if ($alert->status === SecurityAlertStatus::CLOSED) {
                throw ValidationException::withMessages([
                    'status' => 'Reopen this alert before investigating it.',
                ]);
            }

            if ($alert->status === SecurityAlertStatus::INVESTIGATING) {
                return null;
            }

            $alert->status = SecurityAlertStatus::INVESTIGATING;

            return ['status' => SecurityAlertStatus::INVESTIGATING->value];
        });

        return $this->redirectToAlert($securityAlert, 'Alert marked as investigating.');
    }

    public function close(Request $request, SecurityAlert $securityAlert): RedirectResponse
    {
        $this->requires(WebReviewPermission::SECURITY_ALERTS_UPDATE);
        $validated = $request->validate([
            'resolution_reason' => ['required', Rule::enum(SecurityAlertResolutionReason::class)],
        ]);
        /** @var Account $account */
        $account = $request->user();
        $reason = SecurityAlertResolutionReason::from($validated['resolution_reason']);

        $this->recordAction($securityAlert, $account, 'closed', function (SecurityAlert $alert) use ($account, $reason): ?array {
            if ($alert->status === SecurityAlertStatus::CLOSED) {
                throw ValidationException::withMessages([
                    'status' => 'This alert is already closed.',
                ]);
            }

            $alert->forceFill([
                'status' => SecurityAlertStatus::CLOSED,
                'active_deduplication_key' => null,
                'closed_at' => now(),
                'closed_by' => $account->id,
                'resolution_reason' => $reason,
            ]);

            return ['resolution_reason' => $reason->value];
        });

        $webhook = $securityAlert->routeNotificationForDiscord();

        if (! is_string($webhook) || trim($webhook) === '') {
            Log::warning('A resolved security alert was persisted without a Discord notification channel.', [
                'alert_id' => $securityAlert->id,
            ]);
        } else {
            $securityAlert->notify((new SecurityAlertResolvedNotification($securityAlert->id))->afterCommit());
        }

        return $this->redirectToAlert($securityAlert, 'Alert closed.');
    }

    public function reopen(Request $request, SecurityAlert $securityAlert): RedirectResponse
    {
        $this->requires(WebReviewPermission::SECURITY_ALERTS_UPDATE);
        /** @var Account $account */
        $account = $request->user();

        $this->recordAction($securityAlert, $account, 'reopened', function (SecurityAlert $alert): ?array {
            if ($alert->status !== SecurityAlertStatus::CLOSED) {
                throw ValidationException::withMessages([
                    'status' => 'Only closed alerts can be reopened.',
                ]);
            }

            $previousReason = $alert->resolution_reason?->value;
            $hasActiveMatch = SecurityAlert::query()
                ->where('active_deduplication_key', $alert->deduplication_key)
                ->whereIn('status', [
                    SecurityAlertStatus::OPEN->value,
                    SecurityAlertStatus::INVESTIGATING->value,
                ])
                ->where('id', '!=', $alert->id)
                ->exists();

            $alert->forceFill([
                'status' => SecurityAlertStatus::OPEN,
                'active_deduplication_key' => $hasActiveMatch ? null : $alert->deduplication_key,
                'closed_at' => null,
                'closed_by' => null,
                'resolution_reason' => null,
            ]);

            return ['previous_resolution_reason' => $previousReason];
        });

        return $this->redirectToAlert($securityAlert, 'Alert reopened.');
    }

    public function addNote(Request $request, SecurityAlert $securityAlert): RedirectResponse
    {
        $this->requires(WebReviewPermission::SECURITY_ALERTS_UPDATE);
        $validated = $request->validate([
            'note' => ['required', 'string', 'max:5000'],
        ]);
        /** @var Account $account */
        $account = $request->user();

        DB::transaction(function () use ($securityAlert, $account, $validated): void {
            $lockedAlert = SecurityAlert::query()
                ->whereKey($securityAlert->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedAlert->activities()->create([
                'account_id' => $account->id,
                'action' => 'note_added',
                'note' => $validated['note'],
            ]);
        });

        return $this->redirectToAlert($securityAlert, 'Internal note added.');
    }

    public function deleteNote(
        Request $request,
        SecurityAlert $securityAlert,
        SecurityAlertActivity $activity,
    ): RedirectResponse {
        $this->requires(WebReviewPermission::SECURITY_ALERTS_UPDATE);
        /** @var Account $account */
        $account = $request->user();

        abort_unless(
            $activity->action === 'note_added' && $activity->account_id === $account->id,
            404,
        );

        $activity->delete();

        return $this->redirectToAlert($securityAlert, 'Internal note deleted.');
    }

    private function recordAction(
        SecurityAlert $securityAlert,
        Account $account,
        string $action,
        Closure $update,
    ): void {
        DB::transaction(function () use ($securityAlert, $account, $action, $update): void {
            $lockedAlert = SecurityAlert::query()
                ->whereKey($securityAlert->id)
                ->lockForUpdate()
                ->firstOrFail();
            $metadata = $update($lockedAlert);

            if ($metadata === null) {
                return;
            }

            $lockedAlert->save();
            $lockedAlert->activities()->create([
                'account_id' => $account->id,
                'action' => $action,
                'metadata' => $metadata,
            ]);
        });
    }

    /**
     * @return list<array{id: int, event: string, created_at: string}>
     */
    private function relatedAudits(SecurityAlert $alert): array
    {
        if ($alert->player_uuid === null) {
            return [];
        }

        $player = MinecraftPlayer::query()->where('uuid', $alert->player_uuid)->first();
        if ($player === null) {
            return [];
        }

        return Audit::query()
            ->where('auditable_type', $player->getMorphClass())
            ->where('auditable_id', $player->getKey())
            ->latest('created_at')
            ->limit(25)
            ->get(['id', 'event', 'created_at'])
            ->map(fn (Audit $audit): array => [
                'id' => $audit->id,
                'event' => $audit->event,
                'created_at' => $audit->created_at->toIso8601String(),
            ])
            ->all();
    }

    private function redirectToAlert(SecurityAlert $securityAlert, string $message): RedirectResponse
    {
        return to_route(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_SHOW, $securityAlert)
            ->with(['success' => $message]);
    }
}
