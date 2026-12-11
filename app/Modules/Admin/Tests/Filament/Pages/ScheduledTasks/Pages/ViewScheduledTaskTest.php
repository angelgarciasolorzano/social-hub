<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Pages\ViewScheduledTask;
use App\Modules\Admin\Tests\Support\AdminFilamentTestContext;
use Carbon\CarbonImmutable;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;
use Tests\TestCase;

/**
 * A monitored task registered a week ago, daily at 03:00 unless the attributes say otherwise.
 *
 * @param  array<string, mixed>  $attributes
 */
function viewScheduledTaskPageTask(array $attributes = []): MonitoredScheduledTask
{
    $monitoredScheduledTask = new MonitoredScheduledTask;
    $monitoredScheduledTask->forceFill([
        'name' => 'activity-log:purge',
        'type' => 'command',
        'cron_expression' => '0 3 * * *',
        'grace_time_in_minutes' => 5,
        'created_at' => CarbonImmutable::now()->subWeek(),
        ...$attributes,
    ])->save();

    return $monitoredScheduledTask;
}

function viewScheduledTaskPageUrl(MonitoredScheduledTask|int $task): string
{
    return ViewScheduledTask::getUrl(['task' => $task instanceof MonitoredScheduledTask ? $task->id : $task], isAbsolute: false);
}

beforeEach(function (): void {
    /** @var TestCase $testCase */
    $testCase = $this;

    AdminFilamentTestContext::configure($testCase);
    $this->travelTo(CarbonImmutable::parse('2026-12-10 12:00:00', 'UTC'));
});

it('shows the header of the task to a monitoring reader', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader)
        ->saveAppAuthenticationSecret('filament-test-secret');

    $monitoredScheduledTask = viewScheduledTaskPageTask(['last_started_at' => CarbonImmutable::parse('2026-12-10 03:00:00'), 'last_finished_at' => CarbonImmutable::parse('2026-12-10 03:00:05')]);

    $this->get(viewScheduledTaskPageUrl($monitoredScheduledTask))
        ->assertOk()
        ->assertSeeText([
            'Activity log cleanup',
            'Registered as: activity-log:purge',
            'Deletes the activity log entries older than the retention period',
            'Finished',
            'Daily at 03:00',
            '0 3 * * *',
            'UTC',
            '5 minutes',
            'Next runs',
        ])
        ->assertSeeTextInOrder(['Dec 11, 2026 03:00', 'Dec 12, 2026 03:00', 'Dec 13, 2026 03:00', 'Dec 14, 2026 03:00', 'Dec 15, 2026 03:00']);
});

it('describes an unknown task with the generic text and its stored name', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader)
        ->saveAppAuthenticationSecret('filament-test-secret');

    $monitoredScheduledTask = viewScheduledTaskPageTask(['name' => 'reports:send', 'cron_expression' => 'not a cron expression', 'grace_time_in_minutes' => 1]);

    $this->get(viewScheduledTaskPageUrl($monitoredScheduledTask))
        ->assertOk()
        ->assertSeeText(['reports:send', 'A task of the application scheduler.', '1 minute', 'No upcoming runs: its schedule is not valid.'])
        ->assertDontSeeText('Registered as');
});

it('forbids the page without the monitoring view', function (): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin)
        ->saveAppAuthenticationSecret('filament-test-secret');

    $this->get(viewScheduledTaskPageUrl(viewScheduledTaskPageTask()))->assertForbidden();
});

it('responds with not found for a task that does not exist', function (string|int $task): void {
    AdminFilamentTestContext::actingAsAdminWithRoles($this, AdminRole::Admin, AdminRole::AdminMonitoringReader)
        ->saveAppAuthenticationSecret('filament-test-secret');

    $this->get('/admin/scheduled-tasks/'.$task)->assertNotFound();
})->with([
    'unknown id' => [999_999],
    'not an id' => ['abc'],
]);

it('lives at the task path and stays out of the navigation', function (): void {
    expect(ViewScheduledTask::getUrl(['task' => 42], isAbsolute: false))->toBe('/admin/scheduled-tasks/42')
        ->and(ViewScheduledTask::shouldRegisterNavigation())->toBeFalse();
});
