<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Data\MonitoringPeriodSummaryData;
use App\Modules\Admin\Data\ReportChartData;
use App\Modules\Admin\Data\ReportDocumentData;
use App\Modules\Admin\Data\ReportSectionData;
use App\Modules\Admin\Data\SystemInformationData;
use App\Modules\Admin\Enums\MonitoringIncidentStatus;
use App\Modules\Admin\Enums\MonitoringReportType;
use App\Modules\Admin\Enums\MonitoringSeverity;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Config;

/**
 * Writes the report of the whole system in the current language: what it runs with and how it did in the last days,
 * today included.
 */
final readonly class SystemReportBuilder
{
    /**
     * The most incidents its table lists; the report of the incidents has the rest.
     */
    public const int INCIDENTS_LIMIT = 50;

    private const string DIGEST_TEXTS = 'admin/monitoring.digest.';

    public function __construct(
        private ReportContent $reportContent,
        private SystemInformation $systemInformation,
        private MonitoringPeriodSummary $monitoringPeriodSummary,
    ) {}

    public function build(int $days, ?string $generatedBy): ReportDocumentData
    {
        $monitoringPeriodSummaryData = $this->monitoringPeriodSummary->between($this->reportContent->firstDay($days), CarbonImmutable::today());

        return $this->reportContent->document(
            title: MonitoringReportType::System->label(),
            days: $days,
            generatedBy: $generatedBy,
            sections: [
                $this->summarySection($monitoringPeriodSummaryData),
                $this->systemSection(),
                $this->availabilitySection($monitoringPeriodSummaryData->healthCheckAvailability),
                $this->reportContent->incidentsSection($monitoringPeriodSummaryData->incidents, self::INCIDENTS_LIMIT),
                $this->failedTasksSection($monitoringPeriodSummaryData->taskFailures, $days),
                $this->databaseGrowthSection($this->dailySizes($monitoringPeriodSummaryData)),
                $this->backupsSection($monitoringPeriodSummaryData->newestBackupAt),
            ],
        );
    }

    private function summarySection(MonitoringPeriodSummaryData $monitoringPeriodSummaryData): ReportSectionData
    {
        $incidents = $monitoringPeriodSummaryData->incidents;
        $dailySizes = $this->dailySizes($monitoringPeriodSummaryData);
        $latestSize = end($dailySizes);

        return new ReportSectionData($this->reportContent->text('sections.summary'), facts: [
            $this->fact('fields.total_incidents', $this->reportContent->number(\count($incidents))),
            $this->fact('fields.critical_incidents', $this->countIncidents($incidents, static fn (MonitoringIncident $monitoringIncident): bool => $monitoringIncident->severity === MonitoringSeverity::Critical)),
            $this->fact('fields.unresolved_incidents', $this->countIncidents($incidents, static fn (MonitoringIncident $monitoringIncident): bool => $monitoringIncident->status !== MonitoringIncidentStatus::Resolved)),
            $this->fact('sections.failed_tasks', $this->reportContent->number(\count($monitoringPeriodSummaryData->taskFailures))),
            $this->fact('fields.database_size', $latestSize === false ? $this->reportContent->text('not_available') : $this->reportContent->gigabytes($latestSize)),
            $this->fact('fields.newest_backup', $monitoringPeriodSummaryData->newestBackupAt instanceof CarbonImmutable
                ? $this->reportContent->dateTime($monitoringPeriodSummaryData->newestBackupAt)
                : $this->reportContent->text('not_available')),
        ]);
    }

    /**
     * @return array{label: string, value: string}
     */
    private function fact(string $textKey, string $value): array
    {
        return ['label' => $this->reportContent->text($textKey), 'value' => $value];
    }

    /**
     * @param  list<MonitoringIncident>  $incidents
     * @param  callable(MonitoringIncident): bool  $matches
     */
    private function countIncidents(array $incidents, callable $matches): string
    {
        return $this->reportContent->number(\count(array_filter($incidents, $matches)));
    }

    /**
     * One table per group of the system information page, headed by the name of the group.
     */
    private function systemSection(): ReportSectionData
    {
        return new ReportSectionData($this->reportContent->text('sections.system'), tables: array_map(
            fn (SystemInformationData $systemInformationData): array => [
                'headings' => [$systemInformationData->label, $this->reportContent->text('fields.value')],
                'rows' => array_map(static fn (array $row): array => [$row['label'], $row['value']], $systemInformationData->rows),
            ],
            $this->systemInformation->groups(),
        ));
    }

    /**
     * Every check with its availability, the worst one first.
     *
     * @param  array<string, float>  $availability
     */
    private function availabilitySection(array $availability): ReportSectionData
    {
        $title = $this->reportContent->text('sections.availability');

        if ($availability === []) {
            return new ReportSectionData($title, paragraphs: [$this->reportContent->text('no_data')]);
        }

        asort($availability);

        return new ReportSectionData($title, tables: [[
            'headings' => [$this->reportContent->text('fields.check'), $this->reportContent->text('fields.availability')],
            'rows' => array_map(
                fn (string $checkName, float $percentage): array => [
                    MonitoringTargetType::HealthCheck->targetLabel($checkName),
                    $this->reportContent->percentage($percentage),
                ],
                array_keys($availability),
                array_values($availability),
            ),
        ]]);
    }

    /**
     * The tasks that failed. The run history is shorter than the longest period, and then the section says so.
     *
     * @param  array<string, int>  $taskFailures
     */
    private function failedTasksSection(array $taskFailures, int $days): ReportSectionData
    {
        $historyDays = Config::integer('schedule-monitor.delete_log_items_older_than_days');
        $paragraphs = $days > $historyDays
            ? [trans_choice('admin/monitoring.reports.document.task_history_limit', $historyDays)]
            : [];

        $title = $this->reportContent->text('sections.failed_tasks');

        if ($taskFailures === []) {
            return new ReportSectionData($title, paragraphs: [...$paragraphs, TranslatedText::of(self::DIGEST_TEXTS.'scheduled_tasks.none')]);
        }

        return new ReportSectionData($title, paragraphs: $paragraphs, tables: [[
            'headings' => [$this->reportContent->text('fields.task'), $this->reportContent->text('fields.failures')],
            'rows' => array_map(
                fn (string $taskName, int $failures): array => [
                    MonitoringTargetType::ScheduledTask->targetLabel($taskName),
                    $this->reportContent->number($failures),
                ],
                array_keys($taskFailures),
                array_values($taskFailures),
            ),
        ]]);
    }

    /**
     * How the database grew, which takes at least two days to tell.
     *
     * @param  array<string, float>  $dailySizes
     */
    private function databaseGrowthSection(array $dailySizes): ReportSectionData
    {
        $title = $this->reportContent->text('sections.database_growth');

        if (\count($dailySizes) < 2) {
            return new ReportSectionData($title, paragraphs: [TranslatedText::of(self::DIGEST_TEXTS.'database.no_data')]);
        }

        $sizes = array_values($dailySizes);

        return new ReportSectionData(
            title: $title,
            paragraphs: [TranslatedText::of(self::DIGEST_TEXTS.'database.growth', [
                'from' => $this->reportContent->gigabytes($sizes[0]),
                'until' => $this->reportContent->gigabytes($sizes[\count($sizes) - 1]),
            ])],
            charts: [new ReportChartData(
                title: $this->reportContent->text('charts.database_size'),
                type: ReportChartData::TYPE_LINE,
                labels: array_map(
                    fn (string $day): string => $this->reportContent->chartDay(CarbonImmutable::parse($day)),
                    array_keys($dailySizes),
                ),
                series: [['name' => $this->reportContent->text('fields.database_size'), 'values' => $sizes]],
                unit: 'GB',
            )],
        );
    }

    /**
     * The highest size of each day, oldest first: up to a week, the stored points are one per hour.
     *
     * @return array<string, float>
     */
    private function dailySizes(MonitoringPeriodSummaryData $monitoringPeriodSummaryData): array
    {
        $dailySizes = [];

        foreach ($monitoringPeriodSummaryData->databaseSizes as $point) {
            $day = $point['at']->toDateString();
            $dailySizes[$day] = max($dailySizes[$day] ?? $point['value'], $point['value']);
        }

        return $dailySizes;
    }

    private function backupsSection(?CarbonImmutable $newestBackupAt): ReportSectionData
    {
        return new ReportSectionData($this->reportContent->text('sections.backups'), paragraphs: [
            $newestBackupAt instanceof CarbonImmutable
                ? TranslatedText::of(self::DIGEST_TEXTS.'backups.newest', ['date' => $this->reportContent->dateTime($newestBackupAt)])
                : TranslatedText::of(self::DIGEST_TEXTS.'backups.no_data'),
        ]);
    }
}
