<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Data\ReportChartData;
use App\Modules\Admin\Data\ReportDocumentData;
use App\Modules\Admin\Data\ReportSectionData;
use App\Modules\Admin\Enums\MonitoringReportType;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Tables\ScheduledTasksTable;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTaskLogItem;

/**
 * Writes the report of one scheduled task in the current language, with the figures of its detail page. It never
 * carries the output of its command nor the message of a failure: both may hold data that must not leave the panel.
 */
final readonly class ScheduledTaskReportBuilder
{
    /**
     * Shown in the table for a run that has no duration, such as a skipped one.
     */
    private const string NO_DURATION = '—';

    public function __construct(
        private ReportContent $reportContent,
        private ScheduledTaskMonitor $scheduledTaskMonitor,
        private ScheduledTaskStatistics $scheduledTaskStatistics,
    ) {}

    public function build(MonitoredScheduledTask $monitoredScheduledTask, int $days, ?string $generatedBy): ReportDocumentData
    {
        return $this->reportContent->document(
            title: $this->reportContent->text('report_title', [
                'type' => MonitoringReportType::ScheduledTask->label(),
                'target' => ScheduledTasksTable::taskLabel($monitoredScheduledTask),
            ]),
            days: $days,
            generatedBy: $generatedBy,
            sections: [
                $this->summarySection($monitoredScheduledTask),
                $this->statisticsSection($monitoredScheduledTask, $days),
                $this->runtimeSection($monitoredScheduledTask, $days),
                $this->runsSection($monitoredScheduledTask, $days),
                $this->recentRunsSection($monitoredScheduledTask),
            ],
        );
    }

    private function summarySection(MonitoredScheduledTask $monitoredScheduledTask): ReportSectionData
    {
        $status = $this->scheduledTaskMonitor->status($monitoredScheduledTask);

        return new ReportSectionData($this->reportContent->text('sections.summary'), facts: [
            $this->reportContent->fact('fields.name', $monitoredScheduledTask->name),
            $this->reportContent->fact('fields.description', ScheduledTasksTable::taskDescription($monitoredScheduledTask)),
            $this->reportContent->fact('fields.schedule', ScheduledTasksTable::schedule($monitoredScheduledTask->cron_expression)),
            $this->reportContent->fact('fields.status', TranslatedText::of("admin/scheduled-tasks.statuses.{$status}")),
        ]);
    }

    private function statisticsSection(MonitoredScheduledTask $monitoredScheduledTask, int $days): ReportSectionData
    {
        $scheduledTaskPeriodStatisticsData = $this->scheduledTaskStatistics->forPeriod($monitoredScheduledTask, $days);

        return new ReportSectionData($this->reportContent->text('sections.statistics'), facts: [
            $this->reportContent->fact('fields.runs', $this->reportContent->number($scheduledTaskPeriodStatisticsData->runs)),
            $this->reportContent->fact('fields.failures', $this->reportContent->number($scheduledTaskPeriodStatisticsData->failures)),
            $this->reportContent->fact('fields.missed', $this->reportContent->number($scheduledTaskPeriodStatisticsData->missed)),
            $this->reportContent->fact('fields.success_rate', $scheduledTaskPeriodStatisticsData->successRate === null
                ? $this->reportContent->text('not_available')
                : $this->reportContent->percentage($scheduledTaskPeriodStatisticsData->successRate)),
            $this->reportContent->fact('fields.average_duration', $this->duration($scheduledTaskPeriodStatisticsData->averageRuntimeInSeconds)),
            $this->reportContent->fact('fields.slow_duration', $this->duration($scheduledTaskPeriodStatisticsData->p95RuntimeInSeconds)),
        ]);
    }

    private function duration(?float $seconds): string
    {
        return $seconds === null ? $this->reportContent->text('not_available') : ScheduledTasksTable::duration($seconds);
    }

    /**
     * How long each finished run took.
     */
    private function runtimeSection(MonitoredScheduledTask $monitoredScheduledTask, int $days): ReportSectionData
    {
        $title = $this->reportContent->text('sections.runtime');
        $runtimePoints = $this->scheduledTaskStatistics->runtimeSeries($monitoredScheduledTask, $days);

        if ($runtimePoints === []) {
            return $this->sectionWithoutData($title);
        }

        return new ReportSectionData($title, charts: [new ReportChartData(
            title: $this->reportContent->text('charts.runtime'),
            type: ReportChartData::TYPE_LINE,
            labels: array_map(fn (array $runtimePoint): string => $this->reportContent->chartMoment(CarbonImmutable::parse($runtimePoint['at'])), $runtimePoints),
            series: [['name' => $this->reportContent->text('fields.duration'), 'values' => array_column($runtimePoints, 'seconds')]],
            unit: 's',
        )]);
    }

    /**
     * The finished and failed runs of each day, and the ones that never happened.
     */
    private function runsSection(MonitoredScheduledTask $monitoredScheduledTask, int $days): ReportSectionData
    {
        $title = $this->reportContent->text('sections.runs');
        $dailyRunCounts = $this->scheduledTaskStatistics->dailyRunCounts($monitoredScheduledTask, $days);
        $finishedCounts = array_map(\floatval(...), array_column($dailyRunCounts, 'finished'));
        $failedCounts = array_map(\floatval(...), array_column($dailyRunCounts, 'failed'));
        $missedCounts = array_map(\floatval(...), array_column($dailyRunCounts, 'missed'));

        if (array_sum([...$finishedCounts, ...$failedCounts, ...$missedCounts]) === 0.0) {
            return $this->sectionWithoutData($title);
        }

        return new ReportSectionData($title, charts: [new ReportChartData(
            title: $this->reportContent->text('charts.runs_per_day'),
            type: ReportChartData::TYPE_BAR,
            labels: array_map(fn (array $dailyRunCount): string => $this->reportContent->chartDay(CarbonImmutable::parse($dailyRunCount['date'])), $dailyRunCounts),
            series: [
                ['name' => $this->reportContent->text('fields.finished'), 'values' => $finishedCounts],
                ['name' => $this->reportContent->text('fields.failures'), 'values' => $failedCounts],
                ['name' => $this->reportContent->text('fields.missed'), 'values' => $missedCounts, 'muted' => true],
            ],
        )]);
    }

    /**
     * The latest runs, newest first, whatever the period: a task that runs once a day has few in a week.
     */
    private function recentRunsSection(MonitoredScheduledTask $monitoredScheduledTask): ReportSectionData
    {
        $title = $this->reportContent->text('sections.recent_runs');
        $rows = [];

        foreach ($this->scheduledTaskMonitor->recentRuns($monitoredScheduledTask) as $logItem) {
            $rows[] = $this->recentRunRow($logItem);
        }

        return $rows === [] ? $this->sectionWithoutData($title) : new ReportSectionData($title, tables: [[
            'headings' => [
                $this->reportContent->text('fields.date'),
                $this->reportContent->text('fields.result'),
                $this->reportContent->text('fields.duration'),
            ],
            'rows' => $rows,
        ]]);
    }

    /**
     * @return list<string>
     */
    private function recentRunRow(MonitoredScheduledTaskLogItem $monitoredScheduledTaskLogItem): array
    {
        $runtime = $monitoredScheduledTaskLogItem->meta['runtime'] ?? null;

        return [
            $monitoredScheduledTaskLogItem->created_at === null
                ? $this->reportContent->text('not_available')
                : $this->reportContent->dateTime($monitoredScheduledTaskLogItem->created_at->toImmutable()),
            TranslatedText::of("admin/scheduled-tasks.history.results.{$monitoredScheduledTaskLogItem->type}"),
            is_numeric($runtime) ? ScheduledTasksTable::duration((float) $runtime) : self::NO_DURATION,
        ];
    }

    private function sectionWithoutData(string $title): ReportSectionData
    {
        return new ReportSectionData($title, paragraphs: [$this->reportContent->text('no_data')]);
    }
}
