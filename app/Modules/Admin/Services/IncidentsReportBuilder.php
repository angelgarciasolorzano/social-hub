<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Data\ReportChartData;
use App\Modules\Admin\Data\ReportDocumentData;
use App\Modules\Admin\Data\ReportSectionData;
use App\Modules\Admin\Enums\MonitoringIncidentStatus;
use App\Modules\Admin\Enums\MonitoringReportType;
use App\Modules\Admin\Enums\MonitoringSeverity;
use App\Modules\Admin\Models\MonitoringIncident;
use Carbon\CarbonImmutable;

/**
 * Writes the report of the incidents in the current language: the ones that were unresolved at some moment of the
 * last days, today included, with their figures. The figures count them all, also the ones the table leaves out.
 *
 * @phpstan-import-type ReportFact from ReportSectionData
 */
final readonly class IncidentsReportBuilder
{
    /**
     * The most incidents the table lists, so a bad month does not make a file too large to generate.
     */
    public const int INCIDENTS_LIMIT = 500;

    public function __construct(
        private ReportContent $reportContent,
        private MonitoringPeriodSummary $monitoringPeriodSummary,
    ) {}

    public function build(int $days, ?string $generatedBy): ReportDocumentData
    {
        $incidents = $this->monitoringPeriodSummary->incidents($this->reportContent->firstDay($days), CarbonImmutable::today());

        return $this->reportContent->document(
            title: MonitoringReportType::Incidents->label(),
            days: $days,
            generatedBy: $generatedBy,
            sections: [
                new ReportSectionData(
                    title: $this->reportContent->text('sections.statistics'),
                    facts: $this->figures($incidents),
                    charts: $this->dailyCharts($incidents, $days),
                ),
                $this->reportContent->incidentsSection($incidents, self::INCIDENTS_LIMIT),
            ],
        );
    }

    /**
     * The totals, by severity and by status, and how long the resolved ones lasted on average.
     *
     * @param  list<MonitoringIncident>  $incidents
     * @return list<ReportFact>
     */
    private function figures(array $incidents): array
    {
        $severities = array_count_values(array_map(static fn (MonitoringIncident $monitoringIncident): string => $monitoringIncident->severity->value, $incidents));
        $statuses = array_count_values(array_map(static fn (MonitoringIncident $monitoringIncident): string => $monitoringIncident->status->value, $incidents));

        $facts = [
            $this->reportContent->fact('fields.total_incidents', $this->reportContent->number(\count($incidents))),
            $this->reportContent->fact('fields.critical_incidents', $this->reportContent->number($severities[MonitoringSeverity::Critical->value] ?? 0)),
            $this->reportContent->fact('fields.warning_incidents', $this->reportContent->number($severities[MonitoringSeverity::Warning->value] ?? 0)),
        ];

        foreach (MonitoringIncidentStatus::cases() as $monitoringIncidentStatus) {
            $facts[] = [
                'label' => $monitoringIncidentStatus->label(),
                'value' => $this->reportContent->number($statuses[$monitoringIncidentStatus->value] ?? 0),
            ];
        }

        $facts[] = $this->reportContent->fact('fields.average_duration', $this->averageDuration($incidents));

        return $facts;
    }

    /**
     * The average of the resolved incidents: one that is still open has no duration yet.
     *
     * @param  list<MonitoringIncident>  $incidents
     */
    private function averageDuration(array $incidents): string
    {
        $durations = [];

        foreach ($incidents as $incident) {
            if ($incident->resolved_at !== null) {
                $durations[] = $incident->durationInSeconds();
            }
        }

        return $durations === []
            ? $this->reportContent->text('not_available')
            : $this->reportContent->duration((int) round(array_sum($durations) / \count($durations)));
    }

    /**
     * The incidents that started each day, by severity, or no chart when all of them started before the period.
     *
     * @param  list<MonitoringIncident>  $incidents
     * @return list<ReportChartData>
     */
    private function dailyCharts(array $incidents, int $days): array
    {
        $firstDay = $this->reportContent->firstDay($days);
        $labels = [];
        $emptyDays = [];

        for ($dayOffset = 0; $dayOffset < $days; $dayOffset++) {
            $day = $firstDay->addDays($dayOffset);
            $labels[] = $this->reportContent->chartDay($day);
            $emptyDays[$day->toDateString()] = 0.0;
        }

        $criticalCounts = $emptyDays;
        $warningCounts = $emptyDays;

        foreach ($incidents as $incident) {
            $day = $incident->opened_at->toDateString();

            if (! isset($emptyDays[$day])) {
                continue;
            }

            if ($incident->severity === MonitoringSeverity::Critical) {
                $criticalCounts[$day]++;
            } else {
                $warningCounts[$day]++;
            }
        }

        if ($criticalCounts === $emptyDays && $warningCounts === $emptyDays) {
            return [];
        }

        return [new ReportChartData(
            title: $this->reportContent->text('charts.incidents_per_day'),
            type: ReportChartData::TYPE_BAR,
            labels: $labels,
            series: [
                ['name' => $this->reportContent->text('fields.critical_incidents'), 'values' => array_values($criticalCounts)],
                ['name' => $this->reportContent->text('fields.warning_incidents'), 'values' => array_values($warningCounts)],
            ],
        )];
    }
}
