<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Checks\ScheduledTasksCheck;
use App\Modules\Admin\Data\HealthCheckMeasurementData;
use App\Modules\Admin\Data\ReportChartData;
use App\Modules\Admin\Data\ReportDocumentData;
use App\Modules\Admin\Data\ReportSectionData;
use App\Modules\Admin\Enums\MonitoringReportType;
use App\Modules\Admin\Enums\MonitoringTargetType;
use App\Modules\Admin\Filament\Pages\Health\HealthCheckResults;
use App\Modules\Admin\Filament\Pages\Health\Pages\ViewHealthCheck;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;

/**
 * Writes the report of one health check in the current language, with the measurements and limits of its detail page.
 * It never carries the stored messages of its runs: a status change shows its message only when it is one of the
 * checks' known texts (`HealthCheckTexts::knownMessage()`), and a dash otherwise. A check that measures nothing has no measurements nor trend.
 *
 * @phpstan-import-type TrendPoint from HealthCheckTrends
 */
final readonly class HealthCheckReportBuilder
{
    /**
     * The most incidents its table lists; the report of the incidents has the rest.
     */
    public const int INCIDENTS_LIMIT = 50;

    /**
     * Shown in the table of measurements for one without a limit.
     */
    private const string NO_LIMIT = '—';

    private const string NO_MESSAGE = '—';

    public function __construct(
        private ReportContent $reportContent,
        private HealthCheckAvailability $healthCheckAvailability,
        private HealthCheckHistory $healthCheckHistory,
        private HealthCheckMeasurements $healthCheckMeasurements,
        private HealthCheckTexts $healthCheckTexts,
        private HealthCheckTrends $healthCheckTrends,
        private MonitoringPeriodSummary $monitoringPeriodSummary,
    ) {}

    public function build(string $checkName, int $days, ?string $generatedBy): ReportDocumentData
    {
        $measurements = $this->healthCheckMeasurements->forResult($checkName, $this->healthCheckHistory->latest($checkName)->meta ?? []);

        return $this->reportContent->document(
            title: $this->reportContent->text('report_title', [
                'type' => MonitoringReportType::HealthCheck->label(),
                'target' => HealthCheckResults::labelFor($checkName, $checkName),
            ]),
            days: $days,
            generatedBy: $generatedBy,
            sections: [
                $this->summarySection($checkName, $days),
                ...$this->measurementSections($checkName, $measurements, $days),
                $this->statusChangesSection($checkName),
                ...$this->incidentSections($checkName, $days),
            ],
        );
    }

    private function summarySection(string $checkName, int $days): ReportSectionData
    {
        $status = $this->healthCheckHistory->latest($checkName)?->status;
        $availability = $this->healthCheckAvailability->percentage($checkName, $this->reportContent->firstDay($days), CarbonImmutable::today());

        return new ReportSectionData($this->reportContent->text('sections.summary'), facts: [
            $this->reportContent->fact('fields.description', ViewHealthCheck::checkDescription($checkName)),
            $this->reportContent->fact('fields.status', $status === null ? $this->reportContent->text('not_available') : $this->statusLabel($status)),
            $this->reportContent->fact('fields.availability', $availability === null ? $this->reportContent->text('not_available') : $this->reportContent->percentage($availability)),
        ]);
    }

    private function statusLabel(string $status): string
    {
        return HealthCheckResults::translatedText('summaries', $status);
    }

    /**
     * The latest measurements against their limits, and how each one changed: none for a check that measures nothing.
     *
     * @param  list<HealthCheckMeasurementData>  $measurements
     * @return list<ReportSectionData>
     */
    private function measurementSections(string $checkName, array $measurements, int $days): array
    {
        if ($measurements === []) {
            return [];
        }

        $charts = $this->trendCharts($checkName, $measurements, $days);

        return [
            new ReportSectionData($this->reportContent->text('sections.measurements'), tables: [[
                'headings' => [
                    $this->reportContent->text('fields.measurement'),
                    $this->reportContent->text('fields.value'),
                    $this->reportContent->text('fields.warning_limit'),
                    $this->reportContent->text('fields.failure_limit'),
                ],
                'rows' => array_map(fn (HealthCheckMeasurementData $healthCheckMeasurementData): array => [
                    $this->measurementLabel($healthCheckMeasurementData),
                    ViewHealthCheck::formatMeasurementValue($healthCheckMeasurementData->value, $healthCheckMeasurementData->unit),
                    $this->limit($healthCheckMeasurementData->warningAt, $healthCheckMeasurementData),
                    $this->limit($healthCheckMeasurementData->failureAt, $healthCheckMeasurementData),
                ], $measurements),
            ]]),
            new ReportSectionData(
                title: $this->reportContent->text('sections.trend'),
                paragraphs: $charts === [] ? [$this->reportContent->text('no_data')] : [],
                charts: $charts,
            ),
        ];
    }

    private function measurementLabel(HealthCheckMeasurementData $healthCheckMeasurementData): string
    {
        return TranslatedText::of($healthCheckMeasurementData->label, ['table' => (string) $healthCheckMeasurementData->subject]);
    }

    private function limit(?float $limit, HealthCheckMeasurementData $healthCheckMeasurementData): string
    {
        return $limit === null ? self::NO_LIMIT : ViewHealthCheck::formatMeasurementValue($limit, $healthCheckMeasurementData->unit);
    }

    /**
     * One chart per measurement, because their scales differ: a small table would look flat next to a large one.
     *
     * @param  list<HealthCheckMeasurementData>  $measurements
     * @return list<ReportChartData>
     */
    private function trendCharts(string $checkName, array $measurements, int $days): array
    {
        $firstDay = $this->reportContent->firstDay($days);
        $series = $this->healthCheckTrends->series($checkName, $days);
        $charts = [];

        foreach ($measurements as $measurement) {
            $points = array_values(array_filter(
                $series[$measurement->key] ?? [],
                static fn (array $point): bool => $point['at']->greaterThanOrEqualTo($firstDay),
            ));

            if ($points !== []) {
                $charts[] = $this->trendChart($measurement, $points, $days);
            }
        }

        return $charts;
    }

    /**
     * @param  non-empty-list<TrendPoint>  $points
     */
    private function trendChart(HealthCheckMeasurementData $healthCheckMeasurementData, array $points, int $days): ReportChartData
    {
        $label = $this->measurementLabel($healthCheckMeasurementData);
        $unit = trim(TranslatedText::of("admin/health.detail.measurements.units.{$healthCheckMeasurementData->unit}", ['value' => '']));
        $isHourly = $days <= HealthCheckTrends::HISTORY_DAYS;

        return new ReportChartData(
            title: $this->reportContent->text('charts.measurement', ['measurement' => $label]),
            type: ReportChartData::TYPE_LINE,
            labels: array_map(
                fn (array $point): string => $isHourly
                    ? $this->reportContent->chartMoment($point['at'])
                    : $this->reportContent->chartDay($point['at']),
                $points,
            ),
            series: [['name' => $label, 'values' => array_column($points, 'value')]],
            unit: $unit === '' ? null : $unit,
        );
    }

    /**
     * The periods the check spent in each status, newest first, with their known message. The history keeps 7 days,
     * whatever the period.
     */
    private function statusChangesSection(string $checkName): ReportSectionData
    {
        $title = $this->reportContent->text('sections.status_changes');
        $rows = [];

        foreach ($this->healthCheckHistory->statusChanges($checkName, HealthCheckTrends::HISTORY_DAYS) as $statusPeriod) {
            $endedAt = $statusPeriod['endedAt'];

            $rows[] = [
                $this->statusLabel($statusPeriod['status']),
                $this->reportContent->dateTime($statusPeriod['startedAt']),
                $endedAt instanceof CarbonImmutable ? $this->reportContent->dateTime($endedAt) : $this->reportContent->text('still_active'),
                $this->reportContent->duration((int) $statusPeriod['startedAt']->diffInSeconds($endedAt ?? CarbonImmutable::now(), absolute: true)),
                ($statusPeriod['message'] === null ? null : $this->healthCheckTexts->knownMessage($statusPeriod['message'])) ?? self::NO_MESSAGE,
            ];
        }

        if ($rows === []) {
            return new ReportSectionData($title, paragraphs: [$this->reportContent->text('no_data')]);
        }

        return new ReportSectionData($title, tables: [[
            'headings' => [
                $this->reportContent->text('fields.status'),
                $this->reportContent->text('fields.started_at'),
                $this->reportContent->text('fields.ended_at'),
                $this->reportContent->text('fields.duration'),
                TranslatedText::of('admin/health.detail.header.message'),
            ],
            'rows' => $rows,
        ]]);
    }

    /**
     * The incidents of the check in the period. The check of the scheduled tasks has no section, because the
     * incidents are of each task.
     *
     * @return list<ReportSectionData>
     */
    private function incidentSections(string $checkName, int $days): array
    {
        if ($checkName === ScheduledTasksCheck::new()->getName()) {
            return [];
        }

        $incidents = array_values(array_filter(
            $this->monitoringPeriodSummary->incidents($this->reportContent->firstDay($days), CarbonImmutable::today()),
            static fn (MonitoringIncident $monitoringIncident): bool => $monitoringIncident->target_type === MonitoringTargetType::HealthCheck
                && $monitoringIncident->target_key === $checkName,
        ));

        return [$this->reportContent->incidentsSection($incidents, self::INCIDENTS_LIMIT)];
    }
}
