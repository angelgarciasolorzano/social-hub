<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\ScheduledTasks\Widgets;

use App\Modules\Admin\Filament\Concerns\HasDashboardHeadingIcon;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Concerns\DrawsScheduledTaskCharts;
use App\Modules\Admin\Services\ScheduledTaskStatistics;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\App;
use Illuminate\Support\HtmlString;
use Override;

/**
 * Stacked bars of the task's finished and failed runs per day, and of the ones that never happened, over the last 7 or 30
 * days, in the dashboard's style.
 * The counts come from `ScheduledTaskStatistics::dailyRunCounts()`; a day without runs keeps its empty place.
 */
class ScheduledTaskRunsChart extends ChartWidget
{
    use DrawsScheduledTaskCharts;
    use HasDashboardHeadingIcon;

    /**
     * The bar color of each result.
     */
    private const array RESULT_COLORS = [
        'finished' => '#22c55e',
        'failed' => '#ef4444',
        'missed' => '#f59e0b',
    ];

    #[Override]
    protected static bool $isLazy = false;

    #[Override]
    protected ?string $maxHeight = '280px';

    #[Override]
    protected ?string $pollingInterval = null;

    #[Override]
    public function getHeading(): HtmlString
    {
        return self::dashboardHeading(
            TranslatedText::of('admin/scheduled-tasks.detail.charts.runs.heading'),
            Heroicon::OutlinedChartBar,
        );
    }

    #[Override]
    public function getDescription(): string
    {
        return TranslatedText::of('admin/scheduled-tasks.detail.charts.runs.description');
    }

    /**
     * @return array{}|array{datasets: list<array{label: string, data: list<int>, backgroundColor: string, borderColor: string}>, labels: list<string>}
     */
    #[Override]
    protected function getData(): array
    {
        $dailyRunCounts = resolve(ScheduledTaskStatistics::class)->dailyRunCounts($this->chartTask(), $this->chartDays());

        if (array_all($dailyRunCounts, static fn (array $dailyRunCount): bool => $dailyRunCount['finished'] + $dailyRunCount['failed'] + $dailyRunCount['missed'] === 0)) {
            return [];
        }

        $dayFormat = TranslatedText::of('admin/dashboard.chart_date_formats.day');
        $datasets = [];

        foreach (self::RESULT_COLORS as $result => $color) {
            $datasets[] = [
                'label' => TranslatedText::of("admin/scheduled-tasks.detail.charts.runs.{$result}"),
                'data' => array_column($dailyRunCounts, $result),
                'backgroundColor' => $color,
                'borderColor' => $color,
            ];
        }

        return [
            'datasets' => $datasets,
            'labels' => array_map(
                static fn (array $dailyRunCount): string => CarbonImmutable::parse($dailyRunCount['date'])->translatedFormat($dayFormat),
                $dailyRunCounts,
            ),
        ];
    }

    /**
     * The numbers use the panel's language.
     *
     * @return array<string, mixed>
     */
    #[Override]
    protected function getOptions(): array
    {
        return [
            'locale' => App::getLocale(),
            'scales' => [
                'x' => ['stacked' => true],
                'y' => [
                    'stacked' => true,
                    'beginAtZero' => true,
                    'ticks' => ['precision' => 0],
                    'title' => [
                        'display' => true,
                        'text' => TranslatedText::of('admin/scheduled-tasks.detail.charts.runs.axis'),
                    ],
                ],
            ],
        ];
    }

    #[Override]
    protected function getType(): string
    {
        return 'bar';
    }
}
