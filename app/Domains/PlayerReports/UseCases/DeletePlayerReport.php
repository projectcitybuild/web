<?php

namespace App\Domains\PlayerReports\UseCases;

use App\Models\PlayerReport;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use RuntimeException;

final class DeletePlayerReport
{
    public function __construct(
        private FilesystemFactory $filesystem,
    ) {}

    /**
     * Attachments are removed from storage before the report is deleted so that
     * storage failure keeps the report intact.
     *
     * @throws RuntimeException if the stored attachments cannot be deleted
     */
    public function execute(PlayerReport $playerReport): void
    {
        $attachmentPaths = $playerReport->attachments()->pluck('path')->all();
        if ($attachmentPaths !== [] && ! $this->filesystem->disk('player-reports')->delete($attachmentPaths)) {
            throw new RuntimeException('Unable to delete player report attachments.');
        }

        $playerReport->delete();
    }
}
