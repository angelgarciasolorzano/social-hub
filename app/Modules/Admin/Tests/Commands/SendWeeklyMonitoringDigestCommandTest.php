<?php

declare(strict_types=1);

use App\Modules\Admin\Filament\Pages\ScheduledTasks\Tables\ScheduledTasksTable;
use App\Modules\Admin\Models\MonitoredScheduledTask;
use App\Modules\Admin\Notifications\Monitoring\WeeklyMonitoringDigestNotification;
use App\Modules\Admin\Tests\Support\FakeNotificationChannel;
use App\Modules\User\Enums\PreferredLocale;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Spatie\Health\Notifications\Notifiable;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00:00'));
    Exceptions::fake();

    config()->set('health.notifications.enabled', true);
    config()->set('module.admin_monitoring.digest.channels', ['mail', 'slack']);

    $this->mailChannel = FakeNotificationChannel::replace('mail');
    $this->slackChannel = FakeNotificationChannel::replace('slack');
});

/**
 * Run the command, check how it ended and return what it wrote.
 */
function sendWeeklyDigest(int $expectedExitCode = Command::SUCCESS): string
{
    expect(Artisan::call('monitoring:send-weekly-digest'))->toBe($expectedExitCode);

    return Artisan::output();
}

it('covers the previous week from Monday to Sunday when it runs on a Monday', function (): void {
    Notification::fake();

    expect(sendWeeklyDigest())->toContain('from 2026-12-07 to 2026-12-13 was sent');

    Notification::assertSentTo(
        new Notifiable,
        static fn (WeeklyMonitoringDigestNotification $weeklyMonitoringDigestNotification): bool => $weeklyMonitoringDigestNotification->monitoringPeriodSummaryData->firstDay->toDateTimeString() === '2026-12-07 00:00:00'
            && $weeklyMonitoringDigestNotification->monitoringPeriodSummaryData->lastDay->toDateString() === '2026-12-13',
    );
});

it('sends one digest through each configured channel', function (): void {
    sendWeeklyDigest();

    expect($this->mailChannel->notices())->toBe(['weekly digest'])
        ->and($this->slackChannel->notices())->toBe(['weekly digest']);
});

it('sends nothing and ends well with the notices off or without channels', function (string $configKey, mixed $value): void {
    config()->set($configKey, $value);

    expect(sendWeeklyDigest())->toContain('was not sent')
        ->and([...$this->mailChannel->notices(), ...$this->slackChannel->notices()])
        ->toBeEmpty();
})->with([
    'notices off' => ['health.notifications.enabled', false],
    'no channels' => ['module.admin_monitoring.digest.channels', []],
]);

it('ends well when only one channel fails', function (): void {
    $this->mailChannel->failure = 'Connection refused';

    sendWeeklyDigest();

    expect($this->slackChannel->notices())->toBe(['weekly digest']);
    Exceptions::assertReported(static fn (RuntimeException $runtimeException): bool => $runtimeException->getMessage() === 'The notice of the weekly digest could not be sent by mail: Connection refused');
});

it('fails when every channel fails', function (): void {
    $this->mailChannel->failure = 'Connection refused';
    $this->slackChannel->failure = 'Connection refused';

    expect(sendWeeklyDigest(Command::FAILURE))->toContain('could not be sent through any channel');

    Exceptions::assertReportedCount(2);
});

it('shows up in the scheduled tasks with its translated name', function (PreferredLocale $preferredLocale): void {
    app()->setLocale($preferredLocale->value);
    Artisan::call('schedule-monitor:sync');

    $monitoredScheduledTask = MonitoredScheduledTask::query()->where('name', 'monitoring:send-weekly-digest')->sole();

    expect(ScheduledTasksTable::taskLabel($monitoredScheduledTask))
        ->toBe(translatedTextIn($preferredLocale, 'admin/monitoring.scheduled_tasks.tasks.monitoring_send_weekly_digest'));
})->with([PreferredLocale::ENGLISH, PreferredLocale::SPANISH]);
