<?php

declare(strict_types=1);

use App\Modules\Admin\Database\Factories\MonitoringTargetFactory;
use App\Modules\Admin\Enums\MonitoringSeverity;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Models\MonitoringTarget;
use App\Modules\User\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;

function monitoringTargetFactory(): MonitoringTargetFactory
{
    /** @var MonitoringTargetFactory $monitoringTargetFactory */
    $monitoringTargetFactory = MonitoringTarget::factory();

    return $monitoringTargetFactory;
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 12:00:00'));
});

it('stores the severity and the silence of a scheduled task', function (): void {
    monitoringTargetFactory()
        ->forTarget(MonitoringTargetType::ScheduledTask, 'database-backup')
        ->silenced(CarbonImmutable::parse('2026-12-17 08:00:00'))
        ->createOne(['severity' => MonitoringSeverity::Critical]);

    $monitoringTarget = MonitoringTarget::query()->sole();

    expect($monitoringTarget->target_type)->toBe(MonitoringTargetType::ScheduledTask)
        ->and($monitoringTarget->target_key)->toBe('database-backup')
        ->and($monitoringTarget->severity)->toBe(MonitoringSeverity::Critical)
        ->and($monitoringTarget->silenced_until?->toDateTimeString())->toBe('2026-12-17 08:00:00')
        ->and($monitoringTarget->silencedBy)->toBeInstanceOf(User::class);
});

it('is silenced only while its date is in the future', function (?string $silencedUntil, bool $isSilenced): void {
    $monitoringTarget = monitoringTargetFactory()->makeOne([
        'silenced_until' => $silencedUntil === null ? null : CarbonImmutable::parse($silencedUntil),
    ]);

    expect($monitoringTarget->isSilenced())->toBe($isSilenced);
})->with([
    'tomorrow' => ['2026-12-17 12:00:00', true],
    'a second from now' => ['2026-12-16 12:00:01', true],
    'right now' => ['2026-12-16 12:00:00', false],
    'yesterday' => ['2026-12-15 12:00:00', false],
    'never silenced' => [null, false],
]);

it('keeps one row per health check or scheduled task', function (): void {
    monitoringTargetFactory()->forTarget(MonitoringTargetType::HealthCheck, 'Redis')->createOne();
    monitoringTargetFactory()->forTarget(MonitoringTargetType::HealthCheck, 'Queue')->createOne();
    monitoringTargetFactory()->forTarget(MonitoringTargetType::ScheduledTask, 'Redis')->createOne();

    expect(fn (): MonitoringTarget => monitoringTargetFactory()->forTarget(MonitoringTargetType::HealthCheck, 'Redis')->createOne())
        ->toThrow(UniqueConstraintViolationException::class);
});

it('stays silenced when the account that silenced it is deleted', function (): void {
    $monitoringTarget = monitoringTargetFactory()->silenced()->createOne();

    User::query()->findOrFail($monitoringTarget->silenced_by_user_id)->forceDelete();
    $monitoringTarget->refresh();

    expect($monitoringTarget->silenced_by_user_id)->toBeNull()
        ->and($monitoringTarget->isSilenced())->toBeTrue();
});
