<?php

use App\Core\Data\NotificationChannel;
use App\Domains\Captcha\Validator\CaptchaValidator;
use App\Domains\PlayerReports\Data\PlayerReportVisibility;
use App\Domains\PlayerReports\Notifications\PlayerReportCreatedNotification;
use App\Http\Routes\RoutesWebAdmin;
use App\Http\Routes\RoutesWebFront;
use App\Models\Account;
use App\Models\PlayerReport;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

it('renders the report guidance and single-page form', function () {
    $this->get(route(RoutesWebFront::REPORT))
        ->assertOk()
        ->assertSeeText('Understanding the player report process')
        ->assertSeeText('Step 1 of 3')
        ->assertSeeText('3. Report details and review')
        ->assertDontSeeText('4. Review and submit')
        ->assertSee('data-player-report-form', false)
        ->assertSee('id="reporter_email-hint"', false)
        ->assertSee('aria-describedby="reporter_email-hint"', false)
        ->assertSee('name="attachments[]"', false);
});

it('creates a guest report and stores its evidence privately', function () {
    Notification::fake();
    config(['discord.webhook_player_report_staff_channel' => 'https://example.test/standard-webhook']);
    $this->app->instance(CaptchaValidator::class, new class implements CaptchaValidator
    {
        public function passed(?string $token, string $ip): bool
        {
            return true;
        }
    });
    Storage::fake('player-reports');

    $response = $this->post(route(RoutesWebFront::REPORT_SUBMIT), [
        'reporter_name' => 'ReporterName',
        'reporter_contact' => 'Discord: reporter',
        'reporter_email' => 'reporter@example.com',
        'reported_player_name' => 'ReportedPlayer',
        'subject' => 'Inappropriate messages',
        'report_details' => 'The player sent threatening messages in chat.',
        'visibility' => 'standard',
        'captcha-response' => 'valid-token',
        'details' => '',
        'attachments' => [
            UploadedFile::fake()->create('evidence.pdf', 100, 'application/pdf'),
        ],
    ]);

    $report = PlayerReport::query()->with('attachments')->firstOrFail();

    $response
        ->assertRedirect(route(RoutesWebFront::REPORT))
        ->assertSessionHas('success')
        ->assertSessionHas('report_id', $report->id);

    $this->assertModelExists($report);

    expect($report->reporter_account_id)->toBeNull()
        ->and($report->visibility)->toBe(PlayerReportVisibility::STANDARD)
        ->and($report->attachments)->toHaveCount(1);

    Storage::disk('player-reports')
        ->assertExists($report->attachments->first()->path);

    Notification::assertSentTo(
        $report,
        PlayerReportCreatedNotification::class,
        function (PlayerReportCreatedNotification $notification, array $channels) use ($report): bool {
            $message = $notification->toDiscord($report);

            return $channels === [NotificationChannel::DISCORD->value]
                && $message->content === 'A new player report has been submitted.'
                && $message->embeds[0]->url === route(RoutesWebAdmin::REVIEW_PLAYER_REPORTS_SHOW, $report);
        },
    );
    expect($report->routeNotificationFor(NotificationChannel::DISCORD->value))->toBe('https://example.test/standard-webhook');
});

it('associates a signed-in reporter with their account', function () {
    Notification::fake();
    config([
        'discord.webhook_player_report_staff_channel' => 'https://example.test/standard-webhook',
        'discord.webhook_player_report_admin_channel' => 'https://example.test/admin-webhook',
    ]);
    $this->app->instance(CaptchaValidator::class, new class implements CaptchaValidator
    {
        public function passed(?string $token, string $ip): bool
        {
            return true;
        }
    });
    $account = Account::factory()->create();

    $this->actingAs($account)
        ->post(route(RoutesWebFront::REPORT_SUBMIT), [
            'reporter_name' => 'ReporterName',
            'reporter_contact' => 'Discord: reporter',
            'reported_player_name' => 'ReportedPlayer',
            'subject' => 'Harassment',
            'report_details' => 'The player repeatedly harassed me in chat.',
            'visibility' => 'administrators',
            'captcha-response' => 'valid-token',
            'details' => '',
        ])
        ->assertRedirect(route(RoutesWebFront::REPORT));

    $report = PlayerReport::query()->firstOrFail();
    $this->assertDatabaseHas('player_reports', [
        'id' => $report->id,
        'reporter_account_id' => $account->id,
        'visibility' => PlayerReportVisibility::ADMINISTRATORS->value,
    ]);
    Notification::assertSentTo($report, PlayerReportCreatedNotification::class);
    expect($report->routeNotificationFor(NotificationChannel::DISCORD->value))->toBe('https://example.test/admin-webhook');
});

it('rejects incomplete reports without creating a record', function () {
    $this->app->instance(CaptchaValidator::class, new class implements CaptchaValidator
    {
        public function passed(?string $token, string $ip): bool
        {
            return true;
        }
    });

    $this->from(route(RoutesWebFront::REPORT))
        ->post(route(RoutesWebFront::REPORT_SUBMIT), [
            'reporter_name' => 'ReporterName',
            'reporter_contact' => 'Discord: reporter',
            'reporter_email' => 'invalid-email',
            'captcha-response' => 'valid-token',
            'details' => '',
        ])
        ->assertRedirect(route(RoutesWebFront::REPORT))
        ->assertSessionHasErrors(['reporter_email', 'reported_player_name', 'subject', 'report_details', 'visibility']);

    $this->get(route(RoutesWebFront::REPORT))
        ->assertOk()
        ->assertSee('id="reporter_email-error"', false)
        ->assertSee('aria-describedby="reporter_email-hint reporter_email-error"', false)
        ->assertSee('id="reported_player_name-error"', false)
        ->assertSee('aria-describedby="reported_player_name-error"', false)
        ->assertSee('id="report_details-error"', false)
        ->assertSee('aria-describedby="report_details-error"', false);

    $this->assertDatabaseCount('player_reports', 0);
});

it('redirects oversized attachments back with a validation error', function () {
    $this->app->instance(CaptchaValidator::class, new class implements CaptchaValidator
    {
        public function passed(?string $token, string $ip): bool
        {
            return true;
        }
    });

    $this->from(route(RoutesWebFront::REPORT))
        ->post(route(RoutesWebFront::REPORT_SUBMIT), [
            'reporter_name' => 'ReporterName',
            'reporter_contact' => 'Discord: reporter',
            'reported_player_name' => 'ReportedPlayer',
            'subject' => 'Harassment',
            'report_details' => 'The player repeatedly harassed me in chat.',
            'visibility' => 'standard',
            'captcha-response' => 'valid-token',
            'details' => '',
            'attachments' => [
                UploadedFile::fake()->create('oversized.pdf', 5121, 'application/pdf'),
            ],
        ])
        ->assertRedirectToRoute(RoutesWebFront::REPORT)
        ->assertSessionHasErrors(['attachments.0']);

    $this->get(route(RoutesWebFront::REPORT))
        ->assertOk()
        ->assertSeeText('5120 kilobytes');

    $this->assertDatabaseCount('player_reports', 0);
});

it('rejects unsupported attachment types without creating a report', function () {
    $this->app->instance(CaptchaValidator::class, new class implements CaptchaValidator
    {
        public function passed(?string $token, string $ip): bool
        {
            return true;
        }
    });

    $this->from(route(RoutesWebFront::REPORT))
        ->post(route(RoutesWebFront::REPORT_SUBMIT), [
            'reporter_name' => 'ReporterName',
            'reporter_contact' => 'Discord: reporter',
            'reported_player_name' => 'ReportedPlayer',
            'subject' => 'Harassment',
            'report_details' => 'The player repeatedly harassed me in chat.',
            'visibility' => 'standard',
            'captcha-response' => 'valid-token',
            'details' => '',
            'attachments' => [
                UploadedFile::fake()->create('payload.exe', 10, 'application/octet-stream'),
            ],
        ])
        ->assertSessionHasErrors(['attachments.0']);

    $this->assertDatabaseCount('player_reports', 0);
});

it('discards the report and sends no notification when an attachment cannot be stored', function () {
    Notification::fake();
    $this->app->instance(CaptchaValidator::class, new class implements CaptchaValidator
    {
        public function passed(?string $token, string $ip): bool
        {
            return true;
        }
    });

    $disk = Mockery::mock();
    $disk->shouldReceive('putFileAs')->once()->andReturn(false);
    $disk->shouldReceive('delete')->once()->with([])->andReturn(true);
    Storage::shouldReceive('disk')->with('player-reports')->andReturn($disk);

    $this->from(route(RoutesWebFront::REPORT))
        ->post(route(RoutesWebFront::REPORT_SUBMIT), [
            'reporter_name' => 'ReporterName',
            'reporter_contact' => 'Discord: reporter',
            'reported_player_name' => 'ReportedPlayer',
            'subject' => 'Harassment',
            'report_details' => 'The player repeatedly harassed me in chat.',
            'visibility' => 'standard',
            'captcha-response' => 'valid-token',
            'details' => '',
            'attachments' => [
                UploadedFile::fake()->image('evidence.png'),
            ],
        ])
        ->assertServerError();

    $this->assertDatabaseCount('player_reports', 0);
    Notification::assertNothingSent();
});
