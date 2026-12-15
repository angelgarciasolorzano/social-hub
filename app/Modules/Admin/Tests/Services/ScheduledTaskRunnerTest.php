<?php

declare(strict_types=1);

use App\Modules\ActivityLog\Enums\Events\ActivityLogAdminEvent;
use App\Modules\Admin\Database\Seeders\AdminAuthorizationSeeder;
use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Services\ScheduledTaskMonitor;
use App\Modules\Admin\Services\ScheduledTaskRunner;
use App\Modules\User\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Exceptions;
use Spatie\Activitylog\Models\Activity;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTaskLogItem;
use Symfony\Component\Console\Output\BufferedOutput;

beforeEach(function (): void {
    $this->seed(AdminAuthorizationSeeder::class);
});

function runnableTask(string $name): MonitoredScheduledTask
{
    return MonitoredScheduledTask::query()->create([
        'name' => $name,
        'type' => 'command',
        'cron_expression' => '*/5 * * * *',
        'grace_time_in_minutes' => 5,
    ]);
}

function administratorWithRole(AdminRole $adminRole): User
{
    $user = createUser();
    $user->assignRole($adminRole->value);

    return $user;
}

it('runs a safe task once for a monitoring operator and audits who ran it', function (): void {
    $user = administratorWithRole(AdminRole::AdminMonitoringOperator);
    Artisan::shouldReceive('call')->once()->with('horizon:snapshot', [], Mockery::type(BufferedOutput::class))->andReturn(0);

    $exitCode = resolve(ScheduledTaskRunner::class)->run($user, runnableTask('horizon:snapshot'));

    $activity = Activity::query()->sole();

    expect($exitCode)->toBe(0)
        ->and($activity)
        ->event->toBe(ActivityLogAdminEvent::ScheduledTaskRunManually->value)
        ->log_name->toBe('admin')
        ->causer_id->toBe($user->id)
        ->and($activity->properties?->all())->toBe(['task' => 'horizon:snapshot', 'exit_code' => 0]);
});

it('returns and audits the exit code of a failed run', function (): void {
    $user = administratorWithRole(AdminRole::AdminMonitoringOperator);
    Artisan::shouldReceive('call')->once()->with('backup:monitor', [], Mockery::type(BufferedOutput::class))->andReturn(2);

    expect(resolve(ScheduledTaskRunner::class)->run($user, runnableTask('backup:monitor')))->toBe(2)
        ->and(Activity::query()->sole()->properties?->get('exit_code'))->toBe(2);
});

it('counts a command that throws as failed and reports the error', function (): void {
    Exceptions::fake();
    $user = administratorWithRole(AdminRole::AdminMonitoringOperator);
    Artisan::shouldReceive('call')->once()->andThrow(new RuntimeException('Redis is not reachable'));

    expect(resolve(ScheduledTaskRunner::class)->run($user, runnableTask('horizon:snapshot')))->toBe(1);

    Exceptions::assertReported(RuntimeException::class);
});

it('logs a manual run in the task history without touching its last start, finish or failure', function (int $exitCode, string $expectedType): void {
    $user = administratorWithRole(AdminRole::AdminMonitoringOperator);
    $monitoredScheduledTask = runnableTask('backup:monitor');
    Artisan::shouldReceive('call')->once()->with('backup:monitor', [], Mockery::type(BufferedOutput::class))->andReturn($exitCode);

    resolve(ScheduledTaskRunner::class)->run($user, $monitoredScheduledTask);

    $monitoredScheduledTaskLogItem = MonitoredScheduledTaskLogItem::query()->sole();
    $monitoredScheduledTask->refresh();

    expect($monitoredScheduledTaskLogItem->monitored_scheduled_task_id)->toBe($monitoredScheduledTask->id)
        ->and($monitoredScheduledTaskLogItem->type)->toBe($expectedType)
        ->and($monitoredScheduledTaskLogItem->meta)->toMatchArray([
            ScheduledTaskRunner::MANUAL_RUN_META_KEY => true,
            ScheduledTaskRunner::MANUAL_RUN_USER_META_KEY => $user->id,
            'exit_code' => $exitCode,
        ])
        ->and($monitoredScheduledTaskLogItem->meta)->toHaveKeys(['runtime', 'memory'])
        ->and([$monitoredScheduledTask->last_started_at, $monitoredScheduledTask->last_finished_at, $monitoredScheduledTask->last_failed_at])->toBe([null, null, null]);
})->with([
    'finished' => [0, MonitoredScheduledTaskLogItem::TYPE_FINISHED],
    'failed' => [1, MonitoredScheduledTaskLogItem::TYPE_FAILED],
]);

it('logs the error of a manual run that throws', function (): void {
    Exceptions::fake();
    $user = administratorWithRole(AdminRole::AdminMonitoringOperator);
    Artisan::shouldReceive('call')->once()->andThrow(new RuntimeException('Redis is not reachable'));

    resolve(ScheduledTaskRunner::class)->run($user, runnableTask('horizon:snapshot'));

    expect(MonitoredScheduledTaskLogItem::query()->sole()->meta)
        ->toMatchArray([ScheduledTaskRunner::MANUAL_RUN_USER_META_KEY => $user->id, 'exit_code' => 1, 'failure_message' => 'Redis is not reachable']);
});

it('keeps the output of a manual run in its history entry', function (): void {
    $user = administratorWithRole(AdminRole::AdminMonitoringOperator);
    Artisan::shouldReceive('call')->once()->andReturnUsing(static function (string $command, array $parameters, BufferedOutput $bufferedOutput): int {
        $bufferedOutput->write('All backups are healthy.');

        return 0;
    });

    resolve(ScheduledTaskRunner::class)->run($user, runnableTask('backup:monitor'));

    expect(MonitoredScheduledTaskLogItem::query()->sole()->meta['output'] ?? null)->toBe('All backups are healthy.');
});

it('keeps no output for a manual run that prints nothing', function (): void {
    $user = administratorWithRole(AdminRole::AdminMonitoringOperator);
    Artisan::shouldReceive('call')->once()->andReturn(0);

    resolve(ScheduledTaskRunner::class)->run($user, runnableTask('horizon:snapshot'));

    expect(MonitoredScheduledTaskLogItem::query()->sole()->meta)->not->toHaveKey('output');
});

it('cuts the long output of a manual run like a scheduled one', function (): void {
    $user = administratorWithRole(AdminRole::AdminMonitoringOperator);
    Artisan::shouldReceive('call')->once()->andReturnUsing(static function (string $command, array $parameters, BufferedOutput $bufferedOutput): int {
        $bufferedOutput->write(str_repeat('x', ScheduledTaskMonitor::OUTPUT_LIMIT + 50));

        return 0;
    });

    resolve(ScheduledTaskRunner::class)->run($user, runnableTask('backup:monitor'));

    $meta = MonitoredScheduledTaskLogItem::query()->sole()->meta;

    expect($meta['output'] ?? null)->toBe(str_repeat('x', ScheduledTaskMonitor::OUTPUT_LIMIT))
        ->and($meta[ScheduledTaskMonitor::OUTPUT_TRUNCATED_META_KEY] ?? null)->toBeTrue();
});

it('runs and audits nothing for a monitoring reader', function (): void {
    $user = administratorWithRole(AdminRole::AdminMonitoringReader);
    Artisan::shouldReceive('call')->never();

    expect(fn (): int => resolve(ScheduledTaskRunner::class)->run($user, runnableTask('horizon:snapshot')))
        ->toThrow(AuthorizationException::class)
        ->and(Activity::query()->count())->toBe(0)
        ->and(MonitoredScheduledTaskLogItem::query()->count())->toBe(0);
});

it('refuses a task that changes data even for a monitoring operator', function (): void {
    $user = administratorWithRole(AdminRole::AdminMonitoringOperator);
    Artisan::shouldReceive('call')->never();

    expect(fn (): int => resolve(ScheduledTaskRunner::class)->run($user, runnableTask('activity-log:purge')))
        ->toThrow(AuthorizationException::class)
        ->and(Activity::query()->count())->toBe(0)
        ->and(MonitoredScheduledTaskLogItem::query()->count())->toBe(0);
});
