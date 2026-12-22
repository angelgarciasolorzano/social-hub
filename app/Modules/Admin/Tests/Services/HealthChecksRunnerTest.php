<?php

declare(strict_types=1);

use App\Modules\ActivityLog\Enums\Events\ActivityLogAdminEvent;
use App\Modules\Admin\Database\Seeders\AdminAuthorizationSeeder;
use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Services\HealthChecksRunner;
use App\Modules\User\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Artisan;
use Spatie\Activitylog\Models\Activity;
use Spatie\Health\Commands\RunHealthChecksCommand;

/**
 * A user with the given administrative role.
 */
function healthChecksAdministrator(AdminRole $adminRole): User
{
    $user = createUser();
    $user->assignRole($adminRole->value);

    return $user;
}

beforeEach(function (): void {
    $this->seed(AdminAuthorizationSeeder::class);
});

it('runs the checks and audits who asked for them and from where', function (?string $checkName, string $source): void {
    $user = healthChecksAdministrator(AdminRole::AdminMonitoringOperator);
    Artisan::shouldReceive('call')->once()->with(RunHealthChecksCommand::class)->andReturn(0);

    resolve(HealthChecksRunner::class)->run($user, $checkName);

    $activity = Activity::query()->sole();

    expect($activity)
        ->event->toBe(ActivityLogAdminEvent::HealthChecksRun->value)
        ->log_name->toBe('admin')
        ->causer_id->toBe($user->id)
        ->and($activity->properties?->only(['source', 'check'])->all())->toEqual(['source' => $source, 'check' => $checkName]);
})->with([
    'the Health page' => [null, HealthChecksRunner::SOURCE_BOARD],
    'the detail of a check' => ['Database', HealthChecksRunner::SOURCE_DETAIL],
]);

it('refuses an administrator who may not run checks, without running or auditing', function (): void {
    $user = healthChecksAdministrator(AdminRole::AdminMonitoringReader);
    Artisan::shouldReceive('call')->never();

    expect(fn () => resolve(HealthChecksRunner::class)->run($user, 'Database'))->toThrow(AuthorizationException::class)
        ->and(Activity::query()->count())->toBe(0);
});

it('audits nothing when the command throws', function (): void {
    $user = healthChecksAdministrator(AdminRole::AdminMonitoringOperator);
    Artisan::shouldReceive('call')->once()->andThrow(new RuntimeException('The database is not reachable'));

    expect(fn () => resolve(HealthChecksRunner::class)->run($user))->toThrow(RuntimeException::class)
        ->and(Activity::query()->count())->toBe(0);
});
