<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Data\ReportDocumentData;
use App\Modules\Admin\Data\ReportSectionData;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;
use Illuminate\Support\Number;

/**
 * What every monitoring report shares: its cover, its period, the table of incidents and how it writes dates and
 * numbers, always in the current language. No report carries the stored message of a check, a task or an incident.
 *
 * @phpstan-import-type ReportFact from ReportSectionData
 * @phpstan-import-type ReportTable from ReportSectionData
 */
final readonly class ReportContent
{
    private const string TEXTS = 'admin/monitoring.reports.document.';

    /**
     * The document with its cover. Its period ends today, so it also covers what just happened.
     *
     * @param  non-empty-list<ReportSectionData>  $sections
     */
    public function document(string $title, int $days, ?string $generatedBy, array $sections): ReportDocumentData
    {
        return new ReportDocumentData(
            title: $title,
            subtitle: trans_choice('admin/monitoring.reports.period_days', $days),
            period: $this->text('period', [
                'from' => $this->date($this->firstDay($days)),
                'until' => $this->date(CarbonImmutable::today()),
            ]),
            generatedAt: $this->text('generated_at', ['date' => $this->dateTime(CarbonImmutable::now())]),
            generatedBy: $generatedBy === null ? null : $this->text('generated_by', ['name' => $generatedBy]),
            sections: $sections,
        );
    }

    /**
     * The first of the given number of days, today being the last one.
     */
    public function firstDay(int $days): CarbonImmutable
    {
        return CarbonImmutable::today()->subDays($days - 1);
    }

    /**
     * One of the fixed texts of the reports.
     *
     * @param  array<string, string>  $replace
     */
    public function text(string $key, array $replace = []): string
    {
        return TranslatedText::of(self::TEXTS.$key, $replace);
    }

    /**
     * A fact named with one of the fixed texts.
     *
     * @return ReportFact
     */
    public function fact(string $textKey, string $value): array
    {
        return ['label' => $this->text($textKey), 'value' => $value];
    }

    /**
     * The incidents, newest first, as a table with up to `$limit` of them, and how many older ones were left out.
     *
     * @param  list<MonitoringIncident>  $incidents
     */
    public function incidentsSection(array $incidents, int $limit): ReportSectionData
    {
        $title = $this->text('sections.incidents');

        if ($incidents === []) {
            return new ReportSectionData($title, paragraphs: [TranslatedText::of('admin/monitoring.digest.incidents.none')]);
        }

        $omittedCount = \count($incidents) - $limit;

        return new ReportSectionData(
            title: $title,
            paragraphs: $omittedCount > 0 ? [trans_choice(self::TEXTS.'omitted_incidents', $omittedCount)] : [],
            tables: [$this->incidentsTable(\array_slice($incidents, 0, $limit))],
        );
    }

    public function date(CarbonImmutable $date): string
    {
        return $date->translatedFormat(TranslatedText::of('admin/monitoring.digest.date_format'));
    }

    public function dateTime(CarbonImmutable $date): string
    {
        return $date->translatedFormat(TranslatedText::of('admin/monitoring.reports.date_format'));
    }

    /**
     * The day as the axis of a chart shows it, without its year.
     */
    public function chartDay(CarbonImmutable $date): string
    {
        return $date->translatedFormat($this->text('chart_date_format'));
    }

    /**
     * The day and the time as the axis of a chart shows them.
     */
    public function chartMoment(CarbonImmutable $moment): string
    {
        return $this->chartDay($moment).' '.$moment->format('H:i');
    }

    public function number(float|int $number, int $maxPrecision = 0): string
    {
        return (string) Number::format($number, maxPrecision: $maxPrecision, locale: app()->getLocale());
    }

    public function percentage(float $percentage): string
    {
        return $this->text('percentage', ['value' => $this->number($percentage, 1)]);
    }

    public function gigabytes(float $gigabytes): string
    {
        return TranslatedText::of('admin/monitoring.health.detail.measurements.units.gb', ['value' => $this->number($gigabytes, 2)]);
    }

    /**
     * A duration with its two largest units, as the incidents show theirs.
     */
    public function duration(int $seconds): string
    {
        return CarbonInterval::seconds($seconds)
            ->cascade()
            ->locale(app()->getLocale())
            ->forHumans(['parts' => 2]);
    }

    /**
     * @param  list<MonitoringIncident>  $incidents
     * @return ReportTable
     */
    private function incidentsTable(array $incidents): array
    {
        return [
            'headings' => [
                $this->text('fields.target'),
                $this->text('fields.severity'),
                $this->text('fields.started_at'),
                $this->text('fields.ended_at'),
                $this->text('fields.duration'),
            ],
            'rows' => array_map(fn (MonitoringIncident $monitoringIncident): array => [
                $monitoringIncident->targetLabel(),
                $monitoringIncident->severity->label(),
                $this->dateTime($monitoringIncident->opened_at),
                $monitoringIncident->resolved_at === null
                    ? $this->text('still_active')
                    : $this->dateTime($monitoringIncident->resolved_at),
                $monitoringIncident->durationLabel(),
            ], $incidents),
        ];
    }
}
