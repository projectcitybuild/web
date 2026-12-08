<?php

namespace App\Domains\ItemContentModeration\Services;

use App\Domains\ItemContentModeration\Jobs\ScanItemContentAuditJob;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

final class ItemContentModerationOutboxDispatcher
{
    public function dispatchDue(): int
    {
        $this->recoverStuck();

        $batchSize = max(1, (int) config('item_content_moderation.outbox.batch_size', 100));

        $auditIds = DB::table('item_content_moderation_outbox')
            ->where('status', 'pending')
            ->where('next_attempt_at', '<=', now())
            ->orderBy('next_attempt_at')
            ->limit($batchSize)
            ->pluck('audit_id');

        $dispatched = 0;
        foreach ($auditIds as $auditId) {
            $attemptToken = (string) Str::uuid();
            $attemptCount = DB::transaction(function () use ($auditId, $attemptToken): ?int {
                $outbox = DB::table('item_content_moderation_outbox')
                    ->where('audit_id', $auditId)
                    ->where('status', 'pending')
                    ->where('next_attempt_at', '<=', now())
                    ->first();

                if ($outbox === null) {
                    return null;
                }

                $nextAttemptCount = $outbox->attempt_count + 1;
                $claimed = DB::table('item_content_moderation_outbox')
                    ->where('audit_id', $auditId)
                    ->where('status', 'pending')
                    ->where('attempt_count', $outbox->attempt_count)
                    ->update([
                        'status' => 'processing',
                        'attempt_count' => $nextAttemptCount,
                        'dispatched_at' => now(),
                        'attempt_token' => $attemptToken,
                        'processing_started_at' => null,
                        'updated_at' => now(),
                    ]);

                if ($claimed !== 1) {
                    return null;
                }

                DB::table('item_content_audits')
                    ->where('id', $auditId)
                    ->update([
                        'moderation_status' => 'pending',
                        'updated_at' => now(),
                    ]);

                return $nextAttemptCount;
            });

            if ($attemptCount === null) {
                continue;
            }

            try {
                Bus::dispatch(new ScanItemContentAuditJob((string) $auditId, $attemptToken));
                $dispatched++;
            } catch (Throwable $exception) {
                $this->recordFailure(
                    (string) $auditId,
                    $attemptCount,
                    $attemptToken,
                    'Queue dispatch failed: '.$this->failureDescription($exception),
                );
            }
        }

        return $dispatched;
    }

    /**
     * @return array{recovered: int, pending_requeued: int, failed_requeued: int, dispatched: int}
     */
    public function recoverAndDispatch(bool $includeFailed): array
    {
        $recovered = $this->recoverStuck();
        $requeuedPending = $this->requeuePending();
        $requeuedFailed = $includeFailed ? $this->requeueFailed() : 0;
        $dispatched = $this->dispatchDue();

        return [
            'recovered' => $recovered,
            'pending_requeued' => $requeuedPending,
            'failed_requeued' => $requeuedFailed,
            'dispatched' => $dispatched,
        ];
    }

    public function recoverStuck(): int
    {
        $stuckBefore = now()->subMinutes(max(
            1,
            (int) config('item_content_moderation.outbox.stuck_after_minutes', 15),
        ));
        $queueStartBefore = now()->subMinutes(max(
            1,
            (int) config('item_content_moderation.outbox.queue_start_timeout_minutes', 5),
        ));
        $stuckIds = DB::table('item_content_moderation_outbox')
            ->where('status', 'processing')
            ->where(function ($query) use ($stuckBefore, $queueStartBefore): void {
                $query->where(function ($query) use ($stuckBefore): void {
                    $query->whereNotNull('processing_started_at')
                        ->where('processing_started_at', '<=', $stuckBefore);
                })->orWhere(function ($query) use ($queueStartBefore): void {
                    $query->whereNull('processing_started_at')
                        ->whereNotNull('dispatched_at')
                        ->where('dispatched_at', '<=', $queueStartBefore);
                });
            })
            ->orderByRaw('COALESCE(processing_started_at, dispatched_at)')
            ->limit(max(1, (int) config('item_content_moderation.outbox.batch_size', 100)))
            ->pluck('audit_id');

        $recovered = 0;
        foreach ($stuckIds as $auditId) {
            $recovered += DB::transaction(function () use ($auditId, $stuckBefore, $queueStartBefore): int {
                $outbox = DB::table('item_content_moderation_outbox')
                    ->where('audit_id', $auditId)
                    ->where('status', 'processing')
                    ->first();

                if ($outbox === null) {
                    return 0;
                }

                $wasNeverClaimed = $outbox->processing_started_at === null;
                $exhausted = $outbox->attempt_count >= max(
                    1,
                    (int) config('item_content_moderation.outbox.max_attempts', 10),
                );
                $status = $exhausted ? 'failed' : 'pending';
                $staleEntry = DB::table('item_content_moderation_outbox')
                    ->where('audit_id', $auditId)
                    ->where('status', 'processing');

                if ($wasNeverClaimed) {
                    $staleEntry->whereNull('processing_started_at')
                        ->whereNotNull('dispatched_at')
                        ->where('dispatched_at', '<=', $queueStartBefore);
                } else {
                    $staleEntry->where('processing_started_at', '<=', $stuckBefore);
                }
                if ($outbox->attempt_token === null) {
                    $staleEntry->whereNull('attempt_token');
                } else {
                    $staleEntry->where('attempt_token', $outbox->attempt_token);
                }

                $updated = $staleEntry->update([
                    'status' => $status,
                    'next_attempt_at' => now(),
                    'attempt_token' => null,
                    'processing_started_at' => null,
                    'last_error' => $wasNeverClaimed
                        ? 'Recovered a scan dispatch that never started.'
                        : 'Recovered a scan dispatch that remained processing.',
                    'updated_at' => now(),
                ]);

                if ($updated === 1 && $exhausted) {
                    DB::table('item_content_audits')
                        ->where('id', $auditId)
                        ->update([
                            'moderation_status' => 'failed',
                            'updated_at' => now(),
                        ]);
                }

                return $updated;
            });
        }

        return $recovered;
    }

    public function requeueFailed(): int
    {
        return DB::table('item_content_moderation_outbox')
            ->where('status', 'failed')
            ->update([
                'status' => 'pending',
                'attempt_count' => 0,
                'next_attempt_at' => now(),
                'processing_started_at' => null,
                'last_error' => null,
                'updated_at' => now(),
            ]);
    }

    public function requeuePending(): int
    {
        return DB::table('item_content_moderation_outbox')
            ->where('status', 'pending')
            ->update([
                'next_attempt_at' => now(),
                'updated_at' => now(),
            ]);
    }

    public function recordScanFailure(string $auditId, string $attemptToken, Throwable $exception): void
    {
        $outbox = DB::table('item_content_moderation_outbox')
            ->where('audit_id', $auditId)
            ->where('attempt_token', $attemptToken)
            ->first(['attempt_count']);

        if ($outbox === null) {
            if (DB::table('item_content_moderation_outbox')->where('audit_id', $auditId)->exists()) {
                return;
            }

            throw new \LogicException('The item content moderation outbox entry is missing.');
        }

        $this->recordFailure(
            $auditId,
            (int) $outbox->attempt_count,
            $attemptToken,
            'Moderation failed: '.$this->failureDescription($exception),
        );
    }

    private function recordFailure(string $auditId, int $attemptCount, string $attemptToken, string $error): void
    {
        $maxAttempts = max(1, (int) config('item_content_moderation.outbox.max_attempts', 10));
        $exhausted = $attemptCount >= $maxAttempts;
        $baseDelay = max(1, (int) config('item_content_moderation.outbox.retry_base_seconds', 5));
        $maxDelay = max($baseDelay, (int) config('item_content_moderation.outbox.retry_max_seconds', 900));
        $delay = min($maxDelay, $baseDelay * (2 ** min(20, max(0, $attemptCount - 1))));

        $updated = DB::transaction(function () use ($auditId, $attemptToken, $error, $exhausted, $delay): bool {
            $updated = DB::table('item_content_moderation_outbox')
                ->where('audit_id', $auditId)
                ->where('status', 'processing')
                ->where('attempt_token', $attemptToken)
                ->update([
                    'status' => $exhausted ? 'failed' : 'pending',
                    'next_attempt_at' => now()->addSeconds($delay),
                    'attempt_token' => null,
                    'processing_started_at' => null,
                    'last_error' => mb_substr($error, 0, 1000),
                    'updated_at' => now(),
                ]);
            if ($updated !== 1) {
                return false;
            }

            DB::table('item_content_audits')
                ->where('id', $auditId)
                ->update([
                    'moderation_status' => 'failed',
                    'updated_at' => now(),
                ]);

            DB::table('item_content_versions')
                ->whereIn('id', function ($query) use ($auditId): void {
                    $query->select('content_version_id')
                        ->from('item_content_audits')
                        ->where('id', $auditId);
                })
                ->whereNotIn('scan_status', ['clean', 'flagged'])
                ->update([
                    'scan_status' => 'failed',
                    'findings' => '[]',
                    'moderation_results' => '[]',
                    'severity' => null,
                    'updated_at' => now(),
                ]);

            return true;
        });

        if (! $updated) {
            return;
        }

        Log::warning('Item content moderation will be retried.', [
            'audit_id' => $auditId,
            'attempt_count' => $attemptCount,
            'status' => $exhausted ? 'failed' : 'pending',
            'error' => $error,
        ]);
    }

    private function failureDescription(Throwable $exception): string
    {
        if ($exception instanceof RequestException) {
            $status = $exception->response->status();

            return $status === 429
                ? 'OpenAI HTTP 429 rate limit'
                : 'HTTP '.$status;
        }

        if ($exception instanceof ConnectionException) {
            return 'OpenAI timeout or connection failure';
        }

        if ($exception->getPrevious() instanceof RequestException) {
            $status = $exception->getPrevious()->response->status();

            return $status === 429
                ? 'OpenAI HTTP 429 rate limit'
                : 'HTTP '.$status;
        }

        if ($exception->getPrevious() instanceof ConnectionException) {
            return 'OpenAI timeout or connection failure';
        }

        return $exception::class;
    }
}
