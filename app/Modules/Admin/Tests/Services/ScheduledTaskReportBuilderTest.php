<?php

declare(strict_types=1);

use App\Modules\Admin\Data\ReportDocumentData;
use App\Modules\Admin\Data\ReportSectionData;
use App\Modules\Admin\Models\MonitoredScheduledTask;
use App\Modules\Admin\Services\ScheduledTaskReportBuilder;
use App\Modules\Admin\Services\ScheduledTaskStatistics;
use App\Modules\User\Enums\PreferredLocale;
use Carbon\CarbonImmutable;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTaskLogItem;

const TASK_REPORT_SECTIONS = ['summary', 'statistics', 'runtime', 'runs', 'recent_runs'];

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-17 12:00:00'));
    app()->setLocale('en');

    $this->monitoredScheduledTask = MonitoredScheduledTask::query()->create([
        'name' => 'database-backup',
        'type' => 'job',
        'cron_expression' => '0 1 * * *',
        'grace_time_in_minutes' => 5,
    ]);
});

function taskReport(MonitoredScheduledTask $monitoredScheduledTask, int $days = 7, ?string $generatedBy = 'Ada'): ReportDocumentData
{
    return resolve(ScheduledTaskReportBuilder::class)->build($monitoredScheduledTask, $days, $generatedBy);
}

function taskReportSection(MonitoredScheduledTask $monitoredScheduledTask, string $key): ReportSectionData
{
    return taskReport($monitoredScheduledTask)->sections[(int) array_search($key, TASK_REPORT_SECTIONS, true)];
}

/**
 * @param  array<string, int|float|string>  $meta
 */
function storeReportedRun(MonitoredScheduledTask $monitoredScheduledTask, string $type, string $createdAt, array $meta = []): void
{
    new MonitoredScheduledTaskLogItem()->forceFill([
        'monitored_scheduled_task_id' => $monitoredScheduledTask->id,
        'type' => $type,
        'meta' => $meta,
        'created_at' => $createdAt,
    ])->save();
}

it('has its sections in order, in the current language and with the name of the task', function (PreferredLocale $preferredLocale): void {
    app()->setLocale($preferredLocale->value);

    $reportDocumentData = taskReport($this->monitoredScheduledTask);

    expect($reportDocumentData->title)->toBe(implode(': ', [
        translatedTextIn($preferredLocale, 'admin/reports.types.scheduled_task'),
        translatedTextIn($preferredLocale, 'admin/scheduled-tasks.tasks.database_backup'),
    ]))->and(array_column(array_map(static fn (ReportSectionData $reportSectionData): array => ['title' => $reportSectionData->title], $reportDocumentData->sections), 'title'))
        ->toBe(array_map(
            static fn (string $key): string => translatedTextIn($preferredLocale, "admin/reports.document.sections.{$key}"),
            TASK_REPORT_SECTIONS,
        ));
})->with([PreferredLocale::ENGLISH, PreferredLocale::SPANISH]);

it('has the same figures as the page of the task', function (): void {
    storeReportedRun($this->monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, '2026-12-15 01:00:00', ['runtime' => 10]);
    storeReportedRun($this->monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, '2026-12-16 01:00:00', ['runtime' => 20]);
    storeReportedRun($this->monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FAILED, '2026-12-17 01:00:00');
    storeReportedRun($this->monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, '2026-12-01 01:00:00', ['runtime' => 900]);

    $scheduledTaskPeriodStatisticsData = resolve(ScheduledTaskStatistics::class)->forPeriod($this->monitoredScheduledTask, 7);

    expect(array_column(taskReportSection($this->monitoredScheduledTask, 'statistics')->facts, 'value'))
        ->toBe(['3', '1', '0', '66.7 %', '15 s', "{$scheduledTaskPeriodStatisticsData->p95RuntimeInSeconds} s"])
        ->and([$scheduledTaskPeriodStatisticsData->runs, $scheduledTaskPeriodStatisticsData->failures, $scheduledTaskPeriodStatisticsData->successRate, $scheduledTaskPeriodStatisticsData->averageRuntimeInSeconds])
        ->toBe([3, 1, 66.7, 15.0]);
});

it('draws the duration of each finished run and the runs of each day', function (): void {
    storeReportedRun($this->monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, '2026-12-16 01:00:00', ['runtime' => 20.5]);
    storeReportedRun($this->monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FAILED, '2026-12-17 01:00:00');

    $runtimeChart = taskReportSection($this->monitoredScheduledTask, 'runtime')->charts[0];
    $runsChart = taskReportSection($this->monitoredScheduledTask, 'runs')->charts[0];

    expect($runtimeChart->labels)->toBe(['Dec 16 01:00'])
        ->and($runtimeChart->series[0]['values'])->toBe([20.5])
        ->and($runsChart->labels)->toHaveCount(7)
        ->and(array_column($runsChart->series, 'values', 'name'))->toBe([
            'Finished' => [0.0, 0.0, 0.0, 0.0, 0.0, 1.0, 0.0],
            'Failures' => [0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 1.0],
            'Did not run' => [0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0],
        ]);
});

it('counts and draws in gray the runs that never happened, also for a task that never ran', function (): void {
    $this->monitoredScheduledTask->forceFill(['created_at' => CarbonImmutable::now()->subDays(2)])->save();

    $runsChart = taskReportSection($this->monitoredScheduledTask, 'runs')->charts[0];

    expect(array_column(taskReportSection($this->monitoredScheduledTask, 'statistics')->facts, 'value', 'label')['Did not run'])->toBe('2')
        ->and($runsChart->series[2])->toBe(['name' => 'Did not run', 'values' => [0.0, 0.0, 0.0, 0.0, 0.0, 1.0, 1.0], 'muted' => true]);
});

it('lists the latest runs, newest first, even the ones before the period', function (): void {
    storeReportedRun($this->monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FINISHED, '2026-12-01 01:00:00', ['runtime' => 65]);
    storeReportedRun($this->monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_SKIPPED, '2026-12-16 01:00:00');

    expect(taskReportSection($this->monitoredScheduledTask, 'recent_runs')->tables[0]['rows'])->toBe([
        ['Dec 16, 2026 01:00', 'Skipped', '—'],
        ['Dec 1, 2026 01:00', 'Finished', '1 min 5 s'],
    ]);
});

it('is a valid document for a task that never ran', function (): void {
    expect(array_column(taskReportSection($this->monitoredScheduledTask, 'statistics')->facts, 'value'))
        ->toBe(['0', '0', '0', 'Not available', 'Not available', 'Not available'])
        ->and(taskReport($this->monitoredScheduledTask, generatedBy: null)->generatedBy)->toBeNull();

    foreach (['runtime', 'runs', 'recent_runs'] as $key) {
        $reportSectionData = taskReportSection($this->monitoredScheduledTask, $key);

        expect($reportSectionData->paragraphs)->toBe(['There is no data for this period.'])
            ->and([...$reportSectionData->charts, ...$reportSectionData->tables])->toBeEmpty();
    }
});

it('never carries the output of the command nor the message of a failure', function (): void {
    storeReportedRun($this->monitoredScheduledTask, MonitoredScheduledTaskLogItem::TYPE_FAILED, '2026-12-17 01:00:00', [
        'failure_message' => 'SECRET-FAILURE',
        'output' => 'SECRET-OUTPUT',
    ]);

    expect(serialize(taskReport($this->monitoredScheduledTask)))->not->toContain('SECRET');
});
