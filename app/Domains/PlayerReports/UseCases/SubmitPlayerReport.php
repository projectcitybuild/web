<?php

namespace App\Domains\PlayerReports\UseCases;

use App\Domains\PlayerReports\Data\PlayerReportVisibility;
use App\Domains\PlayerReports\Notifications\PlayerReportCreatedNotification;
use App\Models\PlayerReport;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class SubmitPlayerReport
{
    public function __construct(
        private FilesystemFactory $filesystem,
    ) {}

    /**
     * Creates a new player report.
     * Stored attachments are removed if the transaction fails to prevent leaving
     * any orphaned files.
     *
     * @param  array<string, mixed>  $validated
     * @param  array<int, UploadedFile>  $attachments
     *
     * @throws RuntimeException if an attachment cannot be stored
     */
    public function execute(array $validated, array $attachments, ?int $reporterAccountId): PlayerReport
    {
        $storedPaths = [];
        $report = null;

        try {
            $report = DB::transaction(function () use ($validated, $attachments, $reporterAccountId, &$storedPaths): PlayerReport {
                $report = PlayerReport::create([
                    'reporter_account_id' => $reporterAccountId,
                    'reporter_name' => $validated['reporter_name'],
                    'reporter_contact' => $validated['reporter_contact'],
                    'reporter_email' => $validated['reporter_email'] ?? null,
                    'reported_player_name' => $validated['reported_player_name'],
                    'subject' => $validated['subject'],
                    'details' => $validated['report_details'],
                    'visibility' => PlayerReportVisibility::from($validated['visibility']),
                ]);

                foreach ($attachments as $file) {
                    $path = $file->store('player-reports', 'player-reports');
                    if ($path === false) {
                        throw new RuntimeException('Unable to store player report attachment.');
                    }

                    $storedPaths[] = $path;
                    $report->attachments()->create([
                        'path' => $path,
                        'original_name' => $file->getClientOriginalName(),
                        'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
                        'file_size' => $file->getSize(),
                    ]);
                }

                return $report;
            });
        } finally {
            if ($report === null) {
                $this->filesystem->disk('player-reports')->delete($storedPaths);
            }
        }

        $report->notify(new PlayerReportCreatedNotification($report));

        return $report;
    }
}
