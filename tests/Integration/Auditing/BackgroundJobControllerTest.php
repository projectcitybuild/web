<?php

use App\Core\Data\JobQueue;
use App\Core\Domains\Scheduling\Jobs\RunScheduledTask;
use App\Domains\BackgroundJobs\Data\BackgroundJobRunStatus;
use App\Domains\BackgroundJobs\ScheduledTaskRegistry;
use App\Domains\HealthCheck\Jobs\QueueWorkerHeartbeatJob;
use App\Http\Routes\RoutesWebAdmin;
use App\Models\BackgroundJobRun;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['inertia.ssr.enabled' => false]);
});

it('aggregates completed jobs into throughput buckets and queue totals', function () {
    $account = $this->adminAccount();
    $this->travelTo('2026-11-23 12:00:00');

    BackgroundJobRun::factory()->create([
        'job_name' => 'App\\Jobs\\SendMail',
        'queue' => JobQueue::INTERACTIVE->value,
        'status' => BackgroundJobRunStatus::SUCCEEDED,
        'queued_at' => now()->subMinutes(21),
        'started_at' => now()->subMinutes(20),
        'completed_at' => now()->subMinutes(20),
        'duration_ms' => 100,
    ]);
    BackgroundJobRun::factory()->create([
        'job_name' => 'App\\Jobs\\SendDiscordMessage',
        'queue' => JobQueue::DEFAULT->value,
        'status' => BackgroundJobRunStatus::FAILED,
        'queued_at' => now()->subMinutes(26),
        'started_at' => now()->subMinutes(25),
        'completed_at' => now()->subMinutes(25),
        'failed_at' => now()->subMinutes(25),
        'duration_ms' => 300,
    ]);
    BackgroundJobRun::factory()->create([
        'status' => BackgroundJobRunStatus::SUCCEEDED,
        'completed_at' => now()->subDays(2),
    ]);
    BackgroundJobRun::factory()->create([
        'status' => BackgroundJobRunStatus::QUEUED,
        'queued_at' => now()->subMinutes(3),
    ]);
    BackgroundJobRun::factory()->create([
        'status' => BackgroundJobRunStatus::RUNNING,
        'queued_at' => now()->subMinute(),
        'started_at' => now()->subSeconds(30),
    ]);

    $this->actingAs($account)
        ->get(route(RoutesWebAdmin::AUDITING_BACKGROUND_JOBS_INDEX, ['range' => '24h']))
        ->assertInertia(fn (Assert $page) => $page
            ->component('BackgroundJobs/Throughput')
            ->where('range', '24h')
            ->where('dashboard.summary.succeeded', 1)
            ->where('dashboard.summary.failed', 1)
            ->where('dashboard.summary.successRate', 50)
            ->where('dashboard.summary.averageDurationMs', 200)
            ->where('dashboard.buckets.94.succeeded', 1)
            ->where('dashboard.buckets.94.failed', 1)
            ->where('dashboard.queueBuckets.1.queue', JobQueue::INTERACTIVE->value)
            ->where('dashboard.queueBuckets.1.buckets.94.succeeded', 1)
            ->where('dashboard.queueBuckets.1.buckets.94.failed', 0)
            ->where('dashboard.queueBuckets.2.queue', JobQueue::DEFAULT->value)
            ->where('dashboard.queueBuckets.2.buckets.94.succeeded', 0)
            ->where('dashboard.queueBuckets.2.buckets.94.failed', 1)
            ->where('dashboard.queueBreakdown.1.queue', JobQueue::INTERACTIVE->value)
            ->where('dashboard.queueBreakdown.1.count', 1)
            ->where('dashboard.queueBreakdown.2.queue', JobQueue::DEFAULT->value)
            ->where('dashboard.queueBreakdown.2.count', 1)
            ->where('dashboard.queueHealth.pending', 1)
            ->where('dashboard.queueHealth.running', 1)
            ->where('dashboard.queueHealth.failed', 1)
            ->where('dashboard.queueHealth.oldestPendingAt', now()->subMinutes(3)->toISOString())
        );
});

it('returns empty metrics for a valid range with no completed jobs', function () {
    $account = $this->adminAccount();

    $this->actingAs($account)
        ->get(route(RoutesWebAdmin::AUDITING_BACKGROUND_JOBS_INDEX, ['range' => '1h']))
        ->assertInertia(fn (Assert $page) => $page
            ->component('BackgroundJobs/Throughput')
            ->where('dashboard.summary.succeeded', 0)
            ->where('dashboard.summary.failed', 0)
            ->where('dashboard.summary.successRate', null)
            ->where('dashboard.summary.averageDurationMs', null)
            ->has('dashboard.buckets', 60)
            ->has('scheduledTasks')
            ->where('dashboard.queueBreakdown.0.count', 0)
        );
});

it('groups queue key prefixes under their logical queues', function () {
    $account = $this->adminAccount();

    BackgroundJobRun::factory()->create([
        'queue' => 'queue:default',
        'status' => BackgroundJobRunStatus::SUCCEEDED,
        'completed_at' => now()->subMinutes(2),
    ]);
    BackgroundJobRun::factory()->create([
        'queue' => 'queues:bulk',
        'status' => BackgroundJobRunStatus::SUCCEEDED,
        'completed_at' => now()->subMinute(),
    ]);

    $this->actingAs($account)
        ->get(route(RoutesWebAdmin::AUDITING_BACKGROUND_JOBS_INDEX, ['range' => '24h']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('dashboard.queueBreakdown.2.queue', JobQueue::DEFAULT->value)
            ->where('dashboard.queueBreakdown.2.label', 'Default')
            ->where('dashboard.queueBreakdown.2.count', 1)
            ->where('dashboard.queueBuckets.2.buckets.95.succeeded', 1)
            ->where('dashboard.queueBreakdown.3.queue', JobQueue::BULK->value)
            ->where('dashboard.queueBreakdown.3.label', 'Bulk')
            ->where('dashboard.queueBreakdown.3.count', 1)
            ->where('dashboard.queueBuckets.3.buckets.95.succeeded', 1)
        );
});

it('lists scheduled tasks with their frequency and next run countdown', function () {
    $account = $this->adminAccount();
    $this->travelTo('2026-11-23 12:01:00');

    $this->actingAs($account)
        ->get(route(RoutesWebAdmin::AUDITING_BACKGROUND_JOBS_INDEX))
        ->assertInertia(fn (Assert $page) => $page
            ->where('scheduledTasks', fn (Collection $tasks): bool => $tasks->contains(
                fn (array $task): bool => $task['name'] === 'Check queue worker health'
                    && $task['subtitle'] === QueueWorkerHeartbeatJob::class
                    && $task['expression'] === '*/5 * * * *'
                    && $task['frequency'] === 'Every 5 minutes'
                    && $task['nextRunAt'] === '2026-11-23T12:05:00.000000Z'
                    && $task['secondsUntilNextRun'] === 240
            ))
        );
});

it('queues a scheduled task for execution by a queue worker', function () {
    $account = $this->adminAccount();
    $runs = 0;
    $event = app(Schedule::class)->call(function () use (&$runs): void {
        $runs++;
    })->name('background-jobs-queue-test')->everyMinute();
    $event->withAttributes(['admin_title' => 'Queue test task']);
    $task = collect(app(ScheduledTaskRegistry::class)->all())
        ->firstWhere('name', 'Queue test task');
    Queue::fake([RunScheduledTask::class]);

    $this->actingAs($account)
        ->post(route(RoutesWebAdmin::AUDITING_BACKGROUND_JOBS_SCHEDULED_TASKS_QUEUE, $task['id']))
        ->assertRedirect()
        ->assertSessionHas('success', 'Scheduled task queued: Queue test task');

    Queue::assertPushed(
        RunScheduledTask::class,
        fn (RunScheduledTask $job): bool => $job->taskId === $task['id']
            && $job->displayName() === 'Queue test task',
    );
    expect($runs)->toBe(0);

    (new RunScheduledTask($task['id'], 'Queue test task'))->handle(app(ScheduledTaskRegistry::class));

    expect($runs)->toBe(1);
});

it('rejects unknown scheduled task identifiers without queueing work', function () {
    $account = $this->adminAccount();
    Queue::fake([RunScheduledTask::class]);

    $this->actingAs($account)
        ->post(route(RoutesWebAdmin::AUDITING_BACKGROUND_JOBS_SCHEDULED_TASKS_QUEUE, str_repeat('0', 64)))
        ->assertNotFound();

    Queue::assertNothingPushed();
});

it('runs a scheduled task immediately when an administrator requests it', function () {
    $account = $this->adminAccount();
    $runs = 0;
    app(Schedule::class)->call(function () use (&$runs): void {
        $runs++;
    })->name('background-jobs-run-test')->daily();
    $task = collect(app(ScheduledTaskRegistry::class)->all())
        ->firstWhere('name', 'background-jobs-run-test');

    $this->actingAs($account)
        ->post(route(RoutesWebAdmin::AUDITING_BACKGROUND_JOBS_SCHEDULED_TASKS_RUN, $task['id']))
        ->assertRedirect();

    expect($runs)->toBe(1);
});

it('forbids staff from queueing or running scheduled tasks', function () {
    $account = $this->staffAccount();
    $runs = 0;
    app(Schedule::class)->call(function () use (&$runs): void {
        $runs++;
    })->name('background-jobs-staff-test')->everyMinute();
    $task = collect(app(ScheduledTaskRegistry::class)->all())
        ->firstWhere('name', 'background-jobs-staff-test');
    Queue::fake([RunScheduledTask::class]);

    $this->actingAs($account)
        ->post(route(RoutesWebAdmin::AUDITING_BACKGROUND_JOBS_SCHEDULED_TASKS_QUEUE, $task['id']))
        ->assertForbidden();

    $this->post(route(RoutesWebAdmin::AUDITING_BACKGROUND_JOBS_SCHEDULED_TASKS_RUN, $task['id']))
        ->assertForbidden();

    Queue::assertNothingPushed();
    expect($runs)->toBe(0);
});

it('rejects unsupported throughput ranges', function () {
    $account = $this->adminAccount();

    $this->actingAs($account)
        ->get(route(RoutesWebAdmin::AUDITING_BACKGROUND_JOBS_INDEX, ['range' => '365d']))
        ->assertSessionHasErrors('range');
});

it('filters and sorts the background job run list', function () {
    $account = $this->adminAccount();
    $zebra = BackgroundJobRun::factory()->create([
        'job_name' => 'App\\Jobs\\ZebraSync',
        'status' => BackgroundJobRunStatus::FAILED,
        'queue' => 'sync',
    ]);
    $alpha = BackgroundJobRun::factory()->create([
        'job_name' => 'App\\Jobs\\AlphaSync',
        'status' => BackgroundJobRunStatus::FAILED,
        'queue' => 'sync',
    ]);
    BackgroundJobRun::factory()->create([
        'job_name' => 'App\\Jobs\\Unrelated',
        'status' => BackgroundJobRunStatus::QUEUED,
        'queue' => 'sync',
    ]);

    $this->actingAs($account)
        ->get(route(RoutesWebAdmin::AUDITING_BACKGROUND_JOBS_RUNS, [
            'search' => 'Sync',
            'status' => 'failed',
            'queue' => 'sync',
            'sort' => 'job_name',
            'direction' => 'asc',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('BackgroundJobs/RunList')
            ->where('filters.search', 'Sync')
            ->where('filters.status', 'failed')
            ->where('filters.queue', 'sync')
            ->where('sort', 'job_name')
            ->where('direction', 'asc')
            ->has('runs.data', 2)
            ->where('runs.data.0.id', $alpha->id)
            ->where('runs.data.1.id', $zebra->id)
        );
});

it('forbids staff from viewing background job audits', function () {
    $account = $this->staffAccount();

    $this->actingAs($account)
        ->get(route(RoutesWebAdmin::AUDITING_BACKGROUND_JOBS_INDEX))
        ->assertForbidden();

    $this->get(route(RoutesWebAdmin::AUDITING_BACKGROUND_JOBS_RUNS))
        ->assertForbidden();
});

it('renders safe details for an authorized job run', function () {
    $account = $this->adminAccount();
    $run = BackgroundJobRun::factory()->create([
        'metadata' => [
            'discord_user_id' => '123456789012345678',
            'sync_id' => 'sync-123',
        ],
    ]);

    $this->actingAs($account)
        ->get(route(RoutesWebAdmin::AUDITING_BACKGROUND_JOBS_SHOW, $run))
        ->assertInertia(fn (Assert $page) => $page
            ->component('BackgroundJobs/Show')
            ->where('run.id', $run->id)
            ->where('run.queue_label', 'Default')
            ->where('run.metadata.discord_user_id', '123456789012345678')
            ->missing('run.payload')
        );
});

it('requeues an available failed job and resets its tracked run', function () {
    $account = $this->adminAccount();
    config(['queue.default' => 'database']);

    $failedJobUuid = (string) Str::uuid();
    $run = BackgroundJobRun::factory()->create([
        'job_name' => BackgroundJobRetryTestJob::class,
        'status' => BackgroundJobRunStatus::FAILED,
        'failed_job_uuid' => $failedJobUuid,
    ]);
    $payload = json_encode([
        'uuid' => $failedJobUuid,
        'displayName' => BackgroundJobRetryTestJob::class,
        'job' => 'Illuminate\\Queue\\CallQueuedHandler@call',
        'data' => [
            'commandName' => BackgroundJobRetryTestJob::class,
            'command' => serialize(new BackgroundJobRetryTestJob),
        ],
        'background_job_run_id' => $run->id,
        'attempts' => 3,
    ], JSON_THROW_ON_ERROR);
    app('queue.failer')->log('database', 'default', $payload, new RuntimeException('Job failure'));

    $this->actingAs($account)
        ->get(route(RoutesWebAdmin::AUDITING_BACKGROUND_JOBS_SHOW, $run))
        ->assertInertia(fn (Assert $page) => $page->where('can_retry', true));

    $this->post(route(RoutesWebAdmin::AUDITING_BACKGROUND_JOBS_RETRY, $run))
        ->assertRedirect()
        ->assertSessionHas('success', 'Failed job queued for retry: '.BackgroundJobRetryTestJob::class);

    $this->assertDatabaseCount('jobs', 1);
    $this->assertDatabaseCount('failed_jobs', 0);
    $this->assertDatabaseHas('background_job_runs', [
        'id' => $run->id,
        'status' => BackgroundJobRunStatus::QUEUED->value,
        'attempts' => 0,
    ]);
});

it('does not expose requeue for failed runs without an available failed queue record', function () {
    $account = $this->adminAccount();
    $run = BackgroundJobRun::factory()->create([
        'status' => BackgroundJobRunStatus::FAILED,
        'failed_job_uuid' => (string) Str::uuid(),
    ]);

    $this->actingAs($account)
        ->get(route(RoutesWebAdmin::AUDITING_BACKGROUND_JOBS_SHOW, $run))
        ->assertInertia(fn (Assert $page) => $page->where('can_retry', false));

    $this->post(route(RoutesWebAdmin::AUDITING_BACKGROUND_JOBS_RETRY, $run))
        ->assertNotFound();

    $this->assertDatabaseCount('jobs', 0);
});

it('rejects requeueing runs that are no longer failed', function () {
    $account = $this->adminAccount();
    $failedJobUuid = (string) Str::uuid();
    $run = BackgroundJobRun::factory()->create([
        'status' => BackgroundJobRunStatus::SUCCEEDED,
        'failed_job_uuid' => $failedJobUuid,
    ]);
    app('queue.failer')->log(
        'database',
        'default',
        json_encode(['uuid' => $failedJobUuid, 'background_job_run_id' => $run->id], JSON_THROW_ON_ERROR),
        new RuntimeException('Job failure'),
    );

    $this->actingAs($account)
        ->post(route(RoutesWebAdmin::AUDITING_BACKGROUND_JOBS_RETRY, $run))
        ->assertConflict();

    $this->assertDatabaseCount('jobs', 0);
    $this->assertDatabaseCount('failed_jobs', 1);
});

it('forbids staff from requeueing failed jobs', function () {
    $account = $this->staffAccount();
    $run = BackgroundJobRun::factory()->create([
        'status' => BackgroundJobRunStatus::FAILED,
        'failed_job_uuid' => (string) Str::uuid(),
    ]);

    $this->actingAs($account)
        ->post(route(RoutesWebAdmin::AUDITING_BACKGROUND_JOBS_RETRY, $run))
        ->assertForbidden();

    $this->assertDatabaseCount('jobs', 0);
});

final class BackgroundJobRetryTestJob implements ShouldQueue
{
    use Queueable;

    public function handle(): void {}
}
