<?php

declare(strict_types=1);

use App\Modules\ActivityLog\Enums\Events\ActivityLogAdminEvent;
use App\Modules\Admin\Database\Seeders\AdminAuthorizationSeeder;
use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Services\ScheduledTaskRunner;
use App\User\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Exceptions;
use Spatie\Activitylog\Models\Activity;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;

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
    Artisan::shouldReceive('call')->once()->with('horizon:snapshot')->andReturn(0);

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
    Artisan::shouldReceive('call')->once()->with('backup:monitor')->andReturn(2);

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

it('runs and audits nothing for a monitoring reader', function (): void {
    $user = administratorWithRole(AdminRole::AdminMonitoringReader);
    Artisan::shouldReceive('call')->never();

    expect(fn (): int => resolve(ScheduledTaskRunner::class)->run($user, runnableTask('horizon:snapshot')))
        ->toThrow(AuthorizationException::class)
        ->and(Activity::query()->count())->toBe(0);
});

it('refuses a task that changes data even for a monitoring operator', function (): void {
    $user = administratorWithRole(AdminRole::AdminMonitoringOperator);
    Artisan::shouldReceive('call')->never();

    expect(fn (): int => resolve(ScheduledTaskRunner::class)->run($user, runnableTask('activity-log:purge')))
        ->toThrow(AuthorizationException::class)
        ->and(Activity::query()->count())->toBe(0);
});
