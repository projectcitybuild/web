<?php

namespace App\Http\Controllers\Admin\Review\PlayerReports;

use App\Domains\Permissions\AuthorizesPermissions;
use App\Domains\Permissions\WebReviewPermission;
use App\Domains\PlayerReports\Data\PlayerReportStatus;
use App\Domains\PlayerReports\Data\PlayerReportVisibility;
use App\Domains\PlayerReports\Queries\AssignablePlayerReportAccountsQuery;
use App\Domains\PlayerReports\Queries\PlayerReportListQuery;
use App\Domains\PlayerReports\UseCases\AssignPlayerReportAssignees;
use App\Domains\PlayerReports\UseCases\AssignPlayerReportToAccount;
use App\Domains\PlayerReports\UseCases\ChangePlayerReportVisibility;
use App\Domains\PlayerReports\UseCases\CompletePlayerReport;
use App\Domains\PlayerReports\UseCases\DeletePlayerReport;
use App\Http\Controllers\Admin\RendersAdminApp;
use App\Http\Controllers\WebController;
use App\Http\Data\AdminPlayerReportData;
use App\Http\Routes\RoutesWebAdmin;
use App\Models\Account;
use App\Models\PlayerReport;
use App\Models\PlayerReportAttachment;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class PlayerReportController extends WebController
{
    use AuthorizesPermissions;
    use RendersAdminApp;

    public function index(Request $request, PlayerReportListQuery $reportListQuery): Response
    {
        $this->requires(WebReviewPermission::PLAYER_REPORTS_VIEW);

        /** @var Account $account */
        $account = $request->user();
        $statusFilter = $request->string('status')->toString();
        $status = PlayerReportStatus::tryFrom($statusFilter);

        $reports = $reportListQuery->paginate($account, $status)
            ->through(fn (PlayerReport $report): array => AdminPlayerReportData::fromModel($report)->toArray());

        return $this->inertiaRender('PlayerReports/PlayerReportList', [
            'reports' => $reports,
            'filters' => ['status' => $statusFilter],
        ]);
    }

    public function show(
        Request $request,
        PlayerReport $playerReport,
        AssignablePlayerReportAccountsQuery $assignableAccounts,
    ): Response {
        $this->requires(WebReviewPermission::PLAYER_REPORTS_VIEW);
        $this->authorizeVisibility($request, $playerReport);

        $playerReport->load([
            'reporterAccount',
            'assignees.minecraftAccount' => fn (HasMany $query) => $query->orderBy('id'),
            'attachments',
        ]);

        return $this->inertiaRender('PlayerReports/PlayerReportShow', [
            'report' => AdminPlayerReportData::fromModel($playerReport),
            'currentAccountId' => $request->user()->getAuthIdentifier(),
            'canAssignCurrentAccount' => $assignableAccounts->forReport($playerReport)
                ->whereKey($request->user()->getAuthIdentifier())
                ->exists(),
            'canUpdate' => $this->can(WebReviewPermission::PLAYER_REPORTS_UPDATE),
        ]);
    }

    public function destroy(
        Request $request,
        PlayerReport $playerReport,
        DeletePlayerReport $deletePlayerReport,
    ): RedirectResponse {
        abort_unless($request->user()->isAdmin(), 403);

        $deletePlayerReport->execute($playerReport);

        return to_route(RoutesWebAdmin::REVIEW_PLAYER_REPORTS_INDEX)
            ->with(['success' => 'Player report deleted successfully.']);
    }

    public function searchAssignableAccounts(
        Request $request,
        PlayerReport $playerReport,
        AssignablePlayerReportAccountsQuery $assignableAccounts,
    ): JsonResponse {
        $this->requires(WebReviewPermission::PLAYER_REPORTS_UPDATE);
        $this->authorizeVisibility($request, $playerReport);
        $this->ensureOpen($playerReport);

        $validated = $request->validate([
            'search' => ['required', 'string', 'min:2', 'max:64'],
        ]);

        return response()->json($assignableAccounts->search($playerReport, $validated['search']));
    }

    public function updateAssignees(
        Request $request,
        PlayerReport $playerReport,
        AssignablePlayerReportAccountsQuery $assignableAccounts,
        AssignPlayerReportAssignees $assignPlayerReportAssignees,
    ): RedirectResponse {
        $this->requires(WebReviewPermission::PLAYER_REPORTS_UPDATE);
        $this->authorizeVisibility($request, $playerReport);
        $this->ensureOpen($playerReport);

        $staffIds = $assignableAccounts->forReport($playerReport)
            ->pluck('id')
            ->all();

        $validated = $request->validate([
            'assignee_ids' => ['array', 'max:20'],
            'assignee_ids.*' => ['required', 'integer', Rule::in($staffIds)],
        ]);

        /** @var Account $account */
        $account = $request->user();
        $assignPlayerReportAssignees->execute(
            $playerReport,
            $validated['assignee_ids'] ?? [],
            $account,
        );

        return to_route(RoutesWebAdmin::REVIEW_PLAYER_REPORTS_SHOW, $playerReport)
            ->with(['success' => 'Report assignments updated.']);
    }

    public function updateVisibility(
        Request $request,
        PlayerReport $playerReport,
        ChangePlayerReportVisibility $changePlayerReportVisibility,
    ): RedirectResponse {
        abort_unless($request->user()->isAdmin(), 403);

        $validated = $request->validate([
            'visibility' => ['required', Rule::enum(PlayerReportVisibility::class)],
        ]);

        $changePlayerReportVisibility->execute(
            $playerReport,
            PlayerReportVisibility::from($validated['visibility']),
        );

        return to_route(RoutesWebAdmin::REVIEW_PLAYER_REPORTS_SHOW, $playerReport)
            ->with(['success' => 'Report visibility updated.']);
    }

    public function assignToSelf(
        Request $request,
        PlayerReport $playerReport,
        AssignablePlayerReportAccountsQuery $assignableAccounts,
        AssignPlayerReportToAccount $assignPlayerReportToAccount,
    ): RedirectResponse {
        $this->requires(WebReviewPermission::PLAYER_REPORTS_UPDATE);
        $this->authorizeVisibility($request, $playerReport);
        $this->ensureOpen($playerReport);

        /** @var Account $account */
        $account = $request->user();
        abort_unless(
            $assignableAccounts->forReport($playerReport)->whereKey($account->getAuthIdentifier())->exists(),
            403,
        );

        $assignPlayerReportToAccount->execute($playerReport, $account);

        return to_route(RoutesWebAdmin::REVIEW_PLAYER_REPORTS_SHOW, $playerReport)
            ->with(['success' => 'Report assigned to you.']);
    }

    public function complete(
        Request $request,
        PlayerReport $playerReport,
        CompletePlayerReport $completePlayerReport,
    ): RedirectResponse {
        $this->requires(WebReviewPermission::PLAYER_REPORTS_UPDATE);
        $this->authorizeVisibility($request, $playerReport);
        $this->ensureOpen($playerReport);

        $validated = $request->validate([
            'completion_message' => ['nullable', 'string', 'max:5000'],
        ]);

        /** @var Account $account */
        $account = $request->user();
        $completePlayerReport->execute(
            $playerReport,
            $account,
            $validated['completion_message'] ?? null,
        );

        return to_route(RoutesWebAdmin::REVIEW_PLAYER_REPORTS_SHOW, $playerReport)
            ->with(['success' => 'Player report marked as complete.']);
    }

    public function downloadAttachment(
        Request $request,
        PlayerReport $playerReport,
        PlayerReportAttachment $attachment,
    ): StreamedResponse {
        $this->requires(WebReviewPermission::PLAYER_REPORTS_VIEW);
        $this->authorizeVisibility($request, $playerReport);
        abort_unless($attachment->player_report_id === $playerReport->id, 404);

        return Storage::disk('player-reports')->download(
            $attachment->path,
            $attachment->original_name,
            ['Content-Type' => $attachment->mime_type],
        );
    }

    public function previewAttachment(
        Request $request,
        PlayerReport $playerReport,
        PlayerReportAttachment $attachment,
    ): StreamedResponse {
        $this->requires(WebReviewPermission::PLAYER_REPORTS_VIEW);
        $this->authorizeVisibility($request, $playerReport);
        abort_unless($attachment->player_report_id === $playerReport->id, 404);
        abort_unless(in_array($attachment->mime_type, ['image/jpeg', 'image/png', 'image/webp'], true), 404);
        $disk = Storage::disk('player-reports');
        abort_unless($disk->exists($attachment->path), 404);

        return $disk->response(
            $attachment->path,
            headers: [
                'Content-Type' => $attachment->mime_type,
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ],
        );
    }

    private function authorizeVisibility(Request $request, PlayerReport $playerReport): void
    {
        if (
            $playerReport->visibility === PlayerReportVisibility::ADMINISTRATORS
            && ! $request->user()->isAdmin()
        ) {
            abort(404);
        }
    }

    private function ensureOpen(PlayerReport $playerReport): void
    {
        if ($playerReport->status !== PlayerReportStatus::OPEN) {
            throw ValidationException::withMessages([
                'status' => 'This report has already been completed.',
            ]);
        }
    }
}
