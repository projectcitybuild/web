<?php

namespace App\Http\Controllers\Admin\Review\SecurityAlerts;

use App\Domains\Permissions\AuthorizesPermissions;
use App\Domains\Permissions\WebReviewPermission;
use App\Domains\SecurityAlerts\Data\SecurityAlertResolutionReason;
use App\Domains\SecurityAlerts\Data\SecurityAlertSeverity;
use App\Domains\SecurityAlerts\Data\SecurityAlertStatus;
use App\Domains\SecurityAlerts\Queries\SecurityAlertDetailQuery;
use App\Domains\SecurityAlerts\Queries\SecurityAlertListQuery;
use App\Domains\SecurityAlerts\UseCases\AddSecurityAlertNote;
use App\Domains\SecurityAlerts\UseCases\AssignSecurityAlertToAccount;
use App\Domains\SecurityAlerts\UseCases\CloseSecurityAlert;
use App\Domains\SecurityAlerts\UseCases\MarkSecurityAlertInvestigating;
use App\Domains\SecurityAlerts\UseCases\ReopenSecurityAlert;
use App\Domains\SecurityAlerts\UseCases\UnassignSecurityAlert;
use App\Http\Controllers\Admin\RendersAdminApp;
use App\Http\Controllers\WebController;
use App\Http\Data\AdminSecurityAlertData;
use App\Http\Data\AdminSecurityAlertListData;
use App\Http\Routes\RoutesWebAdmin;
use App\Models\Account;
use App\Models\SecurityAlert;
use App\Models\SecurityAlertActivity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Response;

final class SecurityAlertController extends WebController
{
    use AuthorizesPermissions;
    use RendersAdminApp;

    public function index(Request $request, SecurityAlertListQuery $alertListQuery): Response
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

        $alerts = $alertListQuery->paginate($filters)
            ->withQueryString()
            ->through(fn (SecurityAlert $alert): array => AdminSecurityAlertListData::fromModel($alert)->toArray());

        return $this->inertiaRender('SecurityAlerts/SecurityAlertList', [
            'alerts' => $alerts,
            'filters' => $filters,
            'typeOptions' => $alertListQuery->typeOptions(),
            'staffOptions' => $alertListQuery->staffOptions(),
        ]);
    }

    public function show(
        Request $request,
        SecurityAlert $securityAlert,
        SecurityAlertDetailQuery $alertDetailQuery,
    ): Response {
        $this->requires(WebReviewPermission::SECURITY_ALERTS_VIEW);
        /** @var Account $account */
        $account = $request->user();

        $securityAlert->load(['assignee:id,username', 'closedBy:id,username']);
        $activities = $alertDetailQuery->recentActivities($securityAlert);

        return $this->inertiaRender('SecurityAlerts/SecurityAlertShow', [
            'alert' => AdminSecurityAlertData::fromModel($securityAlert, $activities, $account->id),
            'relatedAudits' => $alertDetailQuery->relatedAudits($securityAlert),
            'canUpdate' => $this->can(WebReviewPermission::SECURITY_ALERTS_UPDATE),
        ]);
    }

    public function assignToSelf(
        Request $request,
        SecurityAlert $securityAlert,
        AssignSecurityAlertToAccount $assignSecurityAlertToAccount,
    ): RedirectResponse {
        $this->requires(WebReviewPermission::SECURITY_ALERTS_UPDATE);
        /** @var Account $account */
        $account = $request->user();

        $assignSecurityAlertToAccount->execute($securityAlert, $account);

        return $this->redirectToAlert($securityAlert, 'Alert assigned to you.');
    }

    public function unassign(
        Request $request,
        SecurityAlert $securityAlert,
        UnassignSecurityAlert $unassignSecurityAlert,
    ): RedirectResponse {
        $this->requires(WebReviewPermission::SECURITY_ALERTS_UPDATE);
        /** @var Account $account */
        $account = $request->user();

        $unassignSecurityAlert->execute($securityAlert, $account);

        return $this->redirectToAlert($securityAlert, 'Alert unassigned.');
    }

    public function investigate(
        Request $request,
        SecurityAlert $securityAlert,
        MarkSecurityAlertInvestigating $markSecurityAlertInvestigating,
    ): RedirectResponse {
        $this->requires(WebReviewPermission::SECURITY_ALERTS_UPDATE);
        /** @var Account $account */
        $account = $request->user();

        $markSecurityAlertInvestigating->execute($securityAlert, $account);

        return $this->redirectToAlert($securityAlert, 'Alert marked as investigating.');
    }

    public function close(
        Request $request,
        SecurityAlert $securityAlert,
        CloseSecurityAlert $closeSecurityAlert,
    ): RedirectResponse {
        $this->requires(WebReviewPermission::SECURITY_ALERTS_UPDATE);
        $validated = $request->validate([
            'resolution_reason' => ['required', Rule::enum(SecurityAlertResolutionReason::class)],
        ]);
        /** @var Account $account */
        $account = $request->user();

        $closeSecurityAlert->execute(
            $securityAlert,
            $account,
            SecurityAlertResolutionReason::from($validated['resolution_reason']),
        );

        return $this->redirectToAlert($securityAlert, 'Alert closed.');
    }

    public function reopen(
        Request $request,
        SecurityAlert $securityAlert,
        ReopenSecurityAlert $reopenSecurityAlert,
    ): RedirectResponse {
        $this->requires(WebReviewPermission::SECURITY_ALERTS_UPDATE);
        /** @var Account $account */
        $account = $request->user();

        $reopenSecurityAlert->execute($securityAlert, $account);

        return $this->redirectToAlert($securityAlert, 'Alert reopened.');
    }

    public function addNote(
        Request $request,
        SecurityAlert $securityAlert,
        AddSecurityAlertNote $addSecurityAlertNote,
    ): RedirectResponse {
        $this->requires(WebReviewPermission::SECURITY_ALERTS_UPDATE);
        $validated = $request->validate([
            'note' => ['required', 'string', 'max:5000'],
        ]);
        /** @var Account $account */
        $account = $request->user();

        $addSecurityAlertNote->execute($securityAlert, $account, $validated['note']);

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

    private function redirectToAlert(SecurityAlert $securityAlert, string $message): RedirectResponse
    {
        return to_route(RoutesWebAdmin::REVIEW_SECURITY_ALERTS_SHOW, $securityAlert)
            ->with(['success' => $message]);
    }
}
