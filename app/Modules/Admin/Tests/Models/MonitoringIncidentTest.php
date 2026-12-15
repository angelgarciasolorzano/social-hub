<?php

declare(strict_types=1);

use App\Modules\Admin\Database\Factories\MonitoringIncidentFactory;
use App\Modules\Admin\Enums\MonitoringIncidentKind;
use App\Modules\Admin\Enums\MonitoringSeverity;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\User\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;

function monitoringIncidentFactory(): MonitoringIncidentFactory
{
    /** @var MonitoringIncidentFactory $monitoringIncidentFactory */
    $monitoringIncidentFactory = MonitoringIncident::factory();

    return $monitoringIncidentFactory;
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 12:00:00'));
});

it('lasts from its start until it was resolved', function (): void {
    $monitoringIncident = monitoringIncidentFactory()->resolved()->makeOne([
        'opened_at' => CarbonImmutable::parse('2026-12-16 10:00:00'),
        'resolved_at' => CarbonImmutable::parse('2026-12-16 10:45:00'),
    ]);

    expect($monitoringIncident->durationInSeconds())->toBe(2700);
});

it('lasts until now while it is not resolved', function (): void {
    $monitoringIncident = monitoringIncidentFactory()->makeOne(['opened_at' => CarbonImmutable::parse('2026-12-16 11:59:00')]);

    expect($monitoringIncident->durationInSeconds())->toBe(60);
});

it('is still failing only when an administrator resolved it before it recovered', function (): void {
    expect(monitoringIncidentFactory()->makeOne()->isStillFailing())->toBeFalse()
        ->and(monitoringIncidentFactory()->resolved()->makeOne()->isStillFailing())->toBeFalse()
        ->and(monitoringIncidentFactory()->resolvedByHand()->makeOne()->isStillFailing())->toBeTrue();
});

it('gives each target, kind and subject its own active key', function (): void {
    $activeKeys = [
        MonitoringIncident::activeKeyFor(MonitoringTargetType::HealthCheck, 'Redis', MonitoringIncidentKind::Failure),
        MonitoringIncident::activeKeyFor(MonitoringTargetType::ScheduledTask, 'Redis', MonitoringIncidentKind::Failure),
        MonitoringIncident::activeKeyFor(MonitoringTargetType::HealthCheck, 'DatabaseTableSize', MonitoringIncidentKind::Failure),
        MonitoringIncident::activeKeyFor(MonitoringTargetType::HealthCheck, 'DatabaseTableSize', MonitoringIncidentKind::Anomaly, 'activity_log'),
        MonitoringIncident::activeKeyFor(MonitoringTargetType::HealthCheck, 'DatabaseTableSize', MonitoringIncidentKind::Anomaly, 'jobs'),
    ];

    expect(array_unique($activeKeys))->toHaveCount(5)
        ->and($activeKeys[0])->toBe('health_check:failure:Redis');
});

it('finds the unresolved incidents', function (): void {
    $monitoringIncident = monitoringIncidentFactory()->createOne();
    $acknowledgedIncident = monitoringIncidentFactory()->forTarget(MonitoringTargetType::HealthCheck, 'Queue')->acknowledged()->createOne();
    monitoringIncidentFactory()->resolved()->createOne();
    monitoringIncidentFactory()->forTarget(MonitoringTargetType::HealthCheck, 'Horizon')->resolvedByHand()->createOne();

    expect(MonitoringIncident::query()->unresolved()->orderBy('id')->pluck('id')->all())
        ->toBe([$monitoringIncident->id, $acknowledgedIncident->id]);
});

it('finds the incidents of a target without mixing a check and a task of the same name', function (): void {
    $monitoringIncident = monitoringIncidentFactory()->forTarget(MonitoringTargetType::HealthCheck, 'Redis')->createOne();
    monitoringIncidentFactory()->forTarget(MonitoringTargetType::ScheduledTask, 'Redis')->createOne();

    expect(MonitoringIncident::query()->forTarget(MonitoringTargetType::HealthCheck, 'Redis')->pluck('id')->all())
        ->toBe([$monitoringIncident->id]);
});

it('knows who reviews it and who resolved it', function (): void {
    $monitoringIncident = monitoringIncidentFactory()->acknowledged()->createOne();
    $resolvedIncident = monitoringIncidentFactory()->forTarget(MonitoringTargetType::HealthCheck, 'Queue')->resolvedByHand()->createOne();

    expect($monitoringIncident->acknowledgedBy)->toBeInstanceOf(User::class)
        ->and($monitoringIncident->resolvedBy)->toBeNull()
        ->and($resolvedIncident->resolvedBy)->toBeInstanceOf(User::class);
});

it('prunes only the incidents that recovered before the retention', function (): void {
    $daysAgo = static fn (int $days): CarbonImmutable => CarbonImmutable::now()->subDays($days);

    $monitoringIncident = monitoringIncidentFactory()->resolved()->createOne(['recovered_at' => $daysAgo(364)]);
    $neverRecoveredIncident = monitoringIncidentFactory()->createOne(['opened_at' => $daysAgo(900)]);
    $stillFailingIncident = monitoringIncidentFactory()->forTarget(MonitoringTargetType::HealthCheck, 'Queue')->resolvedByHand()
        ->createOne(['opened_at' => $daysAgo(900), 'resolved_at' => $daysAgo(800)]);
    monitoringIncidentFactory()->resolved()->createOne(['recovered_at' => $daysAgo(366)]);

    Artisan::call('model:prune', ['--model' => [MonitoringIncident::class]]);

    expect(MonitoringIncident::query()->orderBy('id')->pluck('id')->all())
        ->toBe([$monitoringIncident->id, $neverRecoveredIncident->id, $stillFailingIncident->id]);
});

it('builds a growth anomaly of a table with its factory', function (): void {
    $monitoringIncident = monitoringIncidentFactory()->anomaly('jobs')->createOne();
    $monitoringIncident->refresh();

    expect($monitoringIncident->kind)->toBe(MonitoringIncidentKind::Anomaly)
        ->and($monitoringIncident->severity)->toBe(MonitoringSeverity::Warning)
        ->and($monitoringIncident->subject)->toBe('jobs');
});
