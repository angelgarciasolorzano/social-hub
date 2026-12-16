<?php

declare(strict_types=1);

use App\Modules\ActivityLog\Enums\Events\ActivityLogAdminEvent;
use App\Modules\Admin\Database\Seeders\AdminAuthorizationSeeder;
use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Enums\MonitoringSeverity;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Models\MonitoringTarget;
use App\Modules\Admin\Services\MonitoringTargetSettings;
use App\Modules\Admin\Tests\Support\MonitoringFactories;
use App\Modules\User\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    $this->seed(AdminAuthorizationSeeder::class);
    $this->travelTo(CarbonImmutable::parse('2026-12-16 12:00:00'));
});

function monitoringSettingsAdministrator(AdminRole $adminRole = AdminRole::AdminMonitoringOperator): User
{
    $user = createUser();
    $user->assignRole($adminRole->value);

    return $user;
}

function silenceRedis(User $user, string $until = '2026-12-16 14:00:00', string $reason = 'Planned maintenance'): void
{
    resolve(MonitoringTargetSettings::class)
        ->silence($user, MonitoringTargetType::HealthCheck, 'Redis', CarbonImmutable::parse($until), $reason);
}

function changeRedisSeverity(User $user, ?MonitoringSeverity $monitoringSeverity): void
{
    resolve(MonitoringTargetSettings::class)
        ->changeSeverity($user, MonitoringTargetType::HealthCheck, 'Redis', $monitoringSeverity);
}

function redisSeverity(): MonitoringSeverity
{
    return resolve(MonitoringTargetSettings::class)->severity(MonitoringTargetType::HealthCheck, 'Redis');
}

function isRedisSilenced(): bool
{
    return resolve(MonitoringTargetSettings::class)->isSilenced(MonitoringTargetType::HealthCheck, 'Redis');
}

it('uses the configured severity while nobody changed it', function (): void {
    config()->set('module.admin_monitoring.incidents.critical_targets', ['health_check' => ['Redis'], 'scheduled_task' => []]);

    $monitoringTargetSettings = resolve(MonitoringTargetSettings::class);

    expect($monitoringTargetSettings->severity(MonitoringTargetType::HealthCheck, 'Redis'))->toBe(MonitoringSeverity::Critical)
        ->and($monitoringTargetSettings->severity(MonitoringTargetType::HealthCheck, 'DebugMode'))->toBe(MonitoringSeverity::Warning)
        ->and($monitoringTargetSettings->severity(MonitoringTargetType::ScheduledTask, 'Redis'))->toBe(MonitoringSeverity::Warning);
});

it('silences a target until the given moment and audits it', function (): void {
    $user = monitoringSettingsAdministrator();

    silenceRedis($user, reason: '  Planned maintenance  ');

    $monitoringTarget = MonitoringTarget::query()->sole();
    $activity = Activity::query()->sole();

    expect(isRedisSilenced())->toBeTrue()
        ->and($monitoringTarget->silence_reason)->toBe('Planned maintenance')
        ->and($monitoringTarget->silenced_by_user_id)->toBe($user->id)
        ->and($activity->event)->toBe(ActivityLogAdminEvent::MonitoringTargetSilenced->value)
        ->and($activity->causer_id)->toBe($user->id)
        ->and($activity->properties?->all())->toEqual([
            'target_type' => 'health_check',
            'target' => 'Redis',
            'until' => CarbonImmutable::parse('2026-12-16 14:00:00')->toIso8601String(),
            'reason' => 'Planned maintenance',
        ]);

    $this->travelTo(CarbonImmutable::parse('2026-12-16 14:00:00'));

    expect(isRedisSilenced())->toBeFalse();
});

it('replaces the silence of a target and keeps its severity', function (): void {
    $user = monitoringSettingsAdministrator();
    changeRedisSeverity($user, MonitoringSeverity::Warning);
    silenceRedis($user);

    silenceRedis($user, until: '2026-12-18 12:00:00', reason: 'It takes longer');

    $monitoringTarget = MonitoringTarget::query()->sole();

    expect($monitoringTarget->silenced_until?->toDateTimeString())->toBe('2026-12-18 12:00:00')
        ->and($monitoringTarget->silence_reason)->toBe('It takes longer')
        ->and($monitoringTarget->severity)->toBe(MonitoringSeverity::Warning);
});

it('accepts a silence of exactly the longest duration', function (): void {
    silenceRedis(monitoringSettingsAdministrator(), until: '2027-01-15 12:00:00');

    expect(isRedisSilenced())->toBeTrue();
});

it('rejects a silence with a wrong date or reason', function (string $until, string $reason): void {
    $user = monitoringSettingsAdministrator();

    expect(fn () => silenceRedis($user, $until, $reason))->toThrow(InvalidArgumentException::class)
        ->and(MonitoringTarget::query()->count())->toBe(0)
        ->and(Activity::query()->count())->toBe(0);
})->with([
    'a past date' => ['2026-12-16 11:59:59', 'Planned maintenance'],
    'now' => ['2026-12-16 12:00:00', 'Planned maintenance'],
    'more than 30 days' => ['2027-01-15 12:00:01', 'Planned maintenance'],
    'a blank reason' => ['2026-12-16 14:00:00', '   '],
    'a reason that is too long' => ['2026-12-16 14:00:00', str_repeat('a', MonitoringTargetSettings::REASON_MAX_LENGTH + 1)],
]);

it('turns the notices back on and audits it', function (): void {
    $user = monitoringSettingsAdministrator();
    MonitoringFactories::target()->silenced()->createOne();

    resolve(MonitoringTargetSettings::class)->unsilence($user, MonitoringTargetType::HealthCheck, 'Redis');

    $monitoringTarget = MonitoringTarget::query()->sole();
    $activity = Activity::query()->sole();

    expect(isRedisSilenced())->toBeFalse()
        ->and($monitoringTarget->silence_reason)->toBeNull()
        ->and($monitoringTarget->silenced_by_user_id)->toBeNull()
        ->and($activity->event)->toBe(ActivityLogAdminEvent::MonitoringTargetUnsilenced->value)
        ->and($activity->properties?->all())->toEqual(['target_type' => 'health_check', 'target' => 'Redis']);
});

it('changes the severity and goes back to the configured one', function (): void {
    $user = monitoringSettingsAdministrator();

    changeRedisSeverity($user, MonitoringSeverity::Warning);

    expect(redisSeverity())->toBe(MonitoringSeverity::Warning);

    changeRedisSeverity($user, null);

    expect(redisSeverity())->toBe(MonitoringSeverity::Critical)
        ->and(Activity::query()->where('event', ActivityLogAdminEvent::MonitoringSeverityChanged->value)->orderBy('id')->get()
            ->map(static fn (Activity $activity): array => $activity->properties?->all() ?? [])->all())
        ->toEqual([
            ['target_type' => 'health_check', 'target' => 'Redis', 'previous_severity' => 'critical', 'severity' => 'warning', 'uses_default' => false],
            ['target_type' => 'health_check', 'target' => 'Redis', 'previous_severity' => 'warning', 'severity' => 'critical', 'uses_default' => true],
        ]);
});

it('neither stores nor audits a change that changes nothing', function (): void {
    $user = monitoringSettingsAdministrator();

    changeRedisSeverity($user, null);
    resolve(MonitoringTargetSettings::class)->unsilence($user, MonitoringTargetType::HealthCheck, 'Redis');

    expect(MonitoringTarget::query()->count())->toBe(0)
        ->and(Activity::query()->count())->toBe(0);
});

it('refuses a monitoring reader and changes nothing', function (Closure $change): void {
    $user = monitoringSettingsAdministrator(AdminRole::AdminMonitoringReader);
    $monitoringTarget = MonitoringFactories::target()->silenced()->createOne();
    $monitoringTarget->refresh();

    expect(fn () => $change($user))->toThrow(AuthorizationException::class)
        ->and(MonitoringTarget::query()->sole()->getAttributes())->toBe($monitoringTarget->getAttributes())
        ->and(Activity::query()->count())->toBe(0);
})->with([
    'silence' => [static fn (User $user) => silenceRedis($user)],
    'unsilence' => [static fn (User $user) => resolve(MonitoringTargetSettings::class)->unsilence($user, MonitoringTargetType::HealthCheck, 'Redis')],
    'change severity' => [static fn (User $user) => changeRedisSeverity($user, MonitoringSeverity::Critical)],
]);
