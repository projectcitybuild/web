<?php

namespace App\Domains\PlayerReports\UseCases;

use App\Core\Data\NotificationChannel;
use App\Domains\PlayerReports\Data\PlayerReportStatus;
use App\Models\Account;
use App\Models\PlayerReport;
use App\Notifications\PlayerReportCompletedNotification;
use Illuminate\Support\Facades\Notification;

final class CompletePlayerReport
{
    public function execute(PlayerReport $playerReport, Account $resolvedBy, ?string $completionMessage): void
    {
        $playerReport->forceFill([
            'status' => PlayerReportStatus::COMPLETED,
            'completion_message' => $completionMessage,
            'resolved_by_account_id' => $resolvedBy->getAuthIdentifier(),
            'resolved_at' => now(),
        ])->save();

        if ($playerReport->reporter_email !== null && filled($playerReport->completion_message)) {
            $notification = new PlayerReportCompletedNotification(
                reportId: $playerReport->id,
                reportSubject: $playerReport->subject,
                message: $playerReport->completion_message,
            );
            Notification::route(NotificationChannel::MAIL->value, $playerReport->reporter_email)
                ->notify($notification);
        }
    }
}
