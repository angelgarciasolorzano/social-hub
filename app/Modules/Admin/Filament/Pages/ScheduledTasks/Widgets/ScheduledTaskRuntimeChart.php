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
    public ?string $filter = '7';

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
            TranslatedText::of('admin/monitoring.scheduled_tasks.detail.charts.runtime.heading'),
            Heroicon::OutlinedClock,
        );
    }

    #[Override]
    public function getDescription(): string
    {
        return TranslatedText::of('admin/monitoring.scheduled_tasks.detail.charts.runtime.description');
    }

    /**
     * @return array{}|array{datasets: list<array{label: string, data: list<float>, borderColor: string, backgroundColor: string}>, labels: list<string>}
     */
    #[Override]
    protected function getData(): array
    {
        $runtimeSeries = resolve(ScheduledTaskStatistics::class)->runtimeSeries($this->chartTask(), $this->chartDays());

        if ($runtimeSeries === []) {
            return [];
        }

        $dateFormat = TranslatedText::of('admin/monitoring.scheduled_tasks.date_format');

        return [
            'datasets' => [[
                'label' => TranslatedText::of('admin/monitoring.scheduled_tasks.detail.charts.runtime.dataset'),
                'data' => array_column($runtimeSeries, 'seconds'),
                'borderColor' => self::LINE_COLOR,
                'backgroundColor' => self::LINE_COLOR,
            ]],
            'labels' => array_map(
                static fn (array $point): string => CarbonImmutable::parse($point['at'])->translatedFormat($dateFormat),
                $runtimeSeries,
            ),
        ];
    }

    #[Override]
    protected function getType(): string
    {
        return 'line';
    }
}
