<?php

namespace App\Http\Controllers\Front;

use App\Domains\PlayerReports\UseCases\SubmitPlayerReport;
use App\Http\Controllers\WebController;
use App\Http\Requests\StorePlayerReportRequest;
use App\Http\Routes\RoutesWebFront;
use App\Models\Account;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class PlayerReportController extends WebController
{
    public function create(Request $request): View
    {
        $account = $request->user();
        $playerName = $account instanceof Account
            ? $account->minecraftAccount()->value('alias')
            : null;

        return view('front.pages.player-report', [
            'playerName' => $playerName,
            'reporterEmail' => $account instanceof Account ? $account->email : null,
        ]);
    }

    public function store(StorePlayerReportRequest $request, SubmitPlayerReport $submitPlayerReport): RedirectResponse
    {
        $report = $submitPlayerReport->execute(
            $request->validated(),
            $request->file('attachments', []),
            $request->user()?->getAuthIdentifier(),
        );

        return to_route(RoutesWebFront::REPORT)
            ->with([
                'success' => 'Your report has been submitted. Thank you for taking the time to contact us.',
                'report_id' => $report->id,
            ]);
    }
}
