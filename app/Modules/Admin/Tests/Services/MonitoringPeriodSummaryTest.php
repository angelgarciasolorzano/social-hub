<?php

declare(strict_types=1);

use App\Modules\Admin\Checks\DatabaseBackupsCheck;
use App\Modules\Admin\Data\MonitoringPeriodSummaryData;
use App\Modules\Admin\Database\Factories\HealthCheckDailySummaryFactory;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Models\HealthCheckDailySummary;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\Admin\Services\MonitoringPeriodSummary;
use App\Modules\Admin\Tests\Support\MonitoringFactories;
use Carbon\CarbonImmutable;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTaskLogItem;

beforeEach(function (): void {
    // A Monday: the week before goes from the 7th to the 13th.
    $this->travelTo(CarbonImmutable::parse('2026-12-14 08:00:00'));
});

function summaryOfLastWeek(): MonitoringPeriodSummaryData
{
    return resolve(MonitoringPeriodSummary::class)->between(CarbonImmutable::parse('2026-12-07'), CarbonImmutable::parse('2026-12-13'));
}

/**
 * Store a task with one log item of the given type at each moment.
 *
 * @param  list<string>  $moments
 */
function storePeriodTaskRuns(string $name, string $type, array $moments): void
{
    $monitoredScheduledTask = new MonitoredScheduledTask;
    $monitoredScheduledTask->forceFill([
        'name' => $name,
        'type' => 'command',
        'cron_expression' => '0 3 * * *',
        'grace_time_in_minutes' => 5,
    ])->save();

    foreach ($moments as $moment) {
        $monitoredScheduledTaskLogItem = new MonitoredScheduledTaskLogItem;
        $monitoredScheduledTaskLogItem->forceFill([
            'monitored_scheduled_task_id' => $monitoredScheduledTask->id,
            'type' => $type,
            'meta' => [],
            'created_at' => $moment,
        ])->save();
    }
}

function storePeriodIncident(string $checkName, string $openedAt, ?string $resolvedAt = null): void
{
    $monitoringIncidentFactory = MonitoringFactories::incident()->forTarget(MonitoringTargetType::HealthCheck, $checkName);

    if ($resolvedAt !== null) {
        $monitoringIncidentFactory = $monitoringIncidentFactory->resolved()->state(['resolved_at' => $resolvedAt, 'recovered_at' => $resolvedAt]);
    }

    $monitoringIncidentFactory->createOne(['opened_at' => $openedAt]);
}

it('gives the availability of each check in the period', function (): void {
    storeHealthHistoryRun('Redis', 'ok', [], '2026-12-07 00:00:00');
    storeHealthHistoryRun('Redis', 'failed', [], '2026-12-13 23:59:00');
    storeHealthHistoryRun('Redis', 'failed', [], '2026-12-14 07:00:00');
    storeHealthHistoryRun('Horizon', 'ok', [], '2026-12-10 12:00:00');

    expect(summaryOfLastWeek()->healthCheckAvailability)->toEqual(['Redis' => 50.0, 'Horizon' => 100.0]);
});

it('gives the incidents that were unresolved at some moment of the period, newest first', function (): void {
    storePeriodIncident('ResolvedBefore', '2026-12-01 10:00:00', '2026-12-06 23:59:59');
    storePeriodIncident('OpenSinceBefore', '2026-12-01 11:00:00');
    storePeriodIncident('ResolvedInside', '2026-12-02 10:00:00', '2026-12-07 10:00:00');
    storePeriodIncident('OpenedInside', '2026-12-13 10:00:00', '2026-12-13 11:30:00');
    storePeriodIncident('OpenedAfter', '2026-12-14 00:00:00');

    $incidents = summaryOfLastWeek()->incidents;

    expect(array_map(static fn (MonitoringIncident $monitoringIncident): string => $monitoringIncident->target_key, $incidents))
        ->toBe(['OpenedInside', 'ResolvedInside', 'OpenSinceBefore'])
        ->and($incidents[0]->durationInSeconds())->toBe(90 * 60);
});

it('counts the failures of each task in the period, the one that failed most first', function (): void {
    storePeriodTaskRuns('backup:monitor', MonitoredScheduledTaskLogItem::TYPE_FAILED, ['2026-12-08 03:00:00']);
    storePeriodTaskRuns('horizon:snapshot', MonitoredScheduledTaskLogItem::TYPE_FAILED, ['2026-12-07 00:00:00', '2026-12-13 23:59:59', '2026-12-06 23:59:59', '2026-12-14 00:00:00']);
    storePeriodTaskRuns('health:check', MonitoredScheduledTaskLogItem::TYPE_FINISHED, ['2026-12-08 03:00:00']);

    expect(summaryOfLastWeek()->taskFailures)->toBe(['horizon:snapshot' => 2, 'backup:monitor' => 1]);
});

it('gives how the database grew within the period, from the daily summaries and the history', function (): void {
    /** @var HealthCheckDailySummaryFactory $healthCheckDailySummaryFactory */
    $healthCheckDailySummaryFactory = HealthCheckDailySummary::factory();

    foreach (['2026-12-06' => 0.5, '2026-12-07' => 1.0] as $date => $size) {
        $healthCheckDailySummaryFactory->createOne([
            'check_name' => 'DatabaseSize',
            'date' => $date,
            'measurements' => ['database_size' => ['min' => $size, 'max' => $size, 'last' => $size]],
        ]);
    }

    storeHealthHistoryRun('DatabaseSize', 'ok', ['database_size' => 1.5], '2026-12-13 10:00:00');
    storeHealthHistoryRun('DatabaseSize', 'ok', ['database_size' => 3.0], '2026-12-14 07:00:00');

    $databaseSizes = array_map(
        static fn (array $point): array => [$point['at']->toDateString(), $point['value']],
        summaryOfLastWeek()->databaseSizes,
    );

    expect($databaseSizes)->toBe([['2026-12-07', 1.0], ['2026-12-13', 1.5]]);
});

it('reads the date of the newest backup from the latest run of the backups check', function (): void {
    storeHealthHistoryRun('Backups', 'ok', [DatabaseBackupsCheck::NEWEST_BACKUP_AT_META_KEY => '2026-12-12T01:00:00+00:00'], '2026-12-13 10:00:00');
    storeHealthHistoryRun('Backups', 'ok', [DatabaseBackupsCheck::NEWEST_BACKUP_AT_META_KEY => '2026-12-14T01:00:00+00:00'], '2026-12-14 07:00:00');

    expect(summaryOfLastWeek()->newestBackupAt?->toDateTimeString())->toBe('2026-12-14 01:00:00');

    storeHealthHistoryRun('Backups', 'failed', [], '2026-12-14 07:30:00');

    expect(summaryOfLastWeek()->newestBackupAt)->toBeNull();
});

it('is empty without data', function (): void {
    $monitoringPeriodSummaryData = summaryOfLastWeek();

    expect($monitoringPeriodSummaryData->healthCheckAvailability)
        ->toBeEmpty()
        ->and($monitoringPeriodSummaryData->incidents)
        ->toBeEmpty()
        ->and($monitoringPeriodSummaryData->taskFailures)
        ->toBeEmpty()
        ->and($monitoringPeriodSummaryData->databaseSizes)
        ->toBeEmpty()
        ->and($monitoringPeriodSummaryData->newestBackupAt)->toBeNull()
        ->and($monitoringPeriodSummaryData->firstDay->toDateString())->toBe('2026-12-07')
        ->and($monitoringPeriodSummaryData->lastDay->toDateString())->toBe('2026-12-13');
});
