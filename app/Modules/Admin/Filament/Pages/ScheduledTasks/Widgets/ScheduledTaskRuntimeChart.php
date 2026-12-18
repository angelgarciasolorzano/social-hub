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
 * A line of how long each finished run of the task took over the last 7 or 30 days, in the dashboard's style. The
 * points come from `ScheduledTaskStatistics::runtimeSeries()`, at most `MAX_RUNTIME_POINTS` of them.
 */
class ScheduledTaskRuntimeChart extends ChartWidget
{
    use DrawsScheduledTaskCharts;
    use HasDashboardHeadingIcon;

    private const string LINE_COLOR = '#0ea5e9';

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
            TranslatedText::of('admin/scheduled-tasks.detail.charts.runtime.heading'),
            Heroicon::OutlinedClock,
        );
    }

    #[Override]
    public function getDescription(): string
    {
        return TranslatedText::of('admin/scheduled-tasks.detail.charts.runtime.description');
    }

    /**
     * The duration of each finished run in order, with an empty place for each day of the period without any, so the
     * line breaks there instead of joining runs that are days apart.
     *
     * @return array{}|array{datasets: list<array{label: string, data: list<float|null>, borderColor: string, backgroundColor: string, spanGaps: bool}>, labels: list<string>}
     */
    #[Override]
    protected function getData(): array
    {
        $days = $this->chartDays();
        $runtimeSeries = resolve(ScheduledTaskStatistics::class)->runtimeSeries($this->chartTask(), $days);

        if ($runtimeSeries === []) {
            return [];
        }

        $daysWithRuns = array_map(
            static fn (array $point): string => CarbonImmutable::parse($point['at'])->toDateString(),
            $runtimeSeries,
        );
        $places = $runtimeSeries;

        for ($daysAgo = 0; $daysAgo < $days; $daysAgo++) {
            $day = CarbonImmutable::today()->subDays($daysAgo);

            if (! \in_array($day->toDateString(), $daysWithRuns, true)) {
                $places[] = ['at' => $day->toIso8601String(), 'seconds' => null];
            }
        }

        usort($places, static fn (array $first, array $second): int => $first['at'] <=> $second['at']);

        $dayFormat = TranslatedText::of('admin/dashboard.chart_date_formats.day');

        return [
            'datasets' => [[
                'label' => TranslatedText::of('admin/scheduled-tasks.detail.charts.runtime.dataset'),
                'data' => array_column($places, 'seconds'),
                'borderColor' => self::LINE_COLOR,
                'backgroundColor' => self::LINE_COLOR,
                'spanGaps' => false,
            ]],
            'labels' => array_map(
                static fn (array $place): string => CarbonImmutable::parse($place['at'])
                    ->translatedFormat($place['seconds'] === null ? $dayFormat : $dayFormat.', H:i'),
                $places,
            ),
        ];
    }

    /**
     * The unit goes on the axis, so the legend of the only line is left out. The numbers use the panel's language.
     *
     * @return array<string, mixed>
     */
    #[Override]
    protected function getOptions(): array
    {
        return [
            'locale' => App::getLocale(),
            'plugins' => ['legend' => ['display' => false]],
            'scales' => [
                'y' => [
                    'beginAtZero' => true,
                    'title' => [
                        'display' => true,
                        'text' => TranslatedText::of('admin/scheduled-tasks.detail.charts.runtime.dataset'),
                    ],
                ],
            ],
        ];
    }

    #[Override]
    protected function getType(): string
    {
        return 'line';
    }
}
