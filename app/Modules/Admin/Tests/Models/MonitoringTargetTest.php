<?php

declare(strict_types=1);

use App\Modules\Admin\Enums\MonitoringSeverity;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Models\MonitoringTarget;
use App\Modules\Admin\Tests\Support\MonitoringFactories;
use App\Modules\User\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 12:00:00'));
});

it('stores the severity and the silence of a scheduled task', function (): void {
    MonitoringFactories::target()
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
    $monitoringTarget = MonitoringFactories::target()->makeOne([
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
    MonitoringFactories::target()->forTarget(MonitoringTargetType::HealthCheck, 'Redis')->createOne();
    MonitoringFactories::target()->forTarget(MonitoringTargetType::HealthCheck, 'Queue')->createOne();
    MonitoringFactories::target()->forTarget(MonitoringTargetType::ScheduledTask, 'Redis')->createOne();

    expect(fn (): MonitoringTarget => MonitoringFactories::target()->forTarget(MonitoringTargetType::HealthCheck, 'Redis')->createOne())
        ->toThrow(UniqueConstraintViolationException::class);
});

it('stays silenced when the account that silenced it is deleted', function (): void {
    $monitoringTarget = MonitoringFactories::target()->silenced()->createOne();

    User::query()->findOrFail($monitoringTarget->silenced_by_user_id)->forceDelete();
    $monitoringTarget->refresh();

    expect($monitoringTarget->silenced_by_user_id)->toBeNull()
        ->and($monitoringTarget->isSilenced())->toBeTrue();
});
