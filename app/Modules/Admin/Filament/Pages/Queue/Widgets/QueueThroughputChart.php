<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\Queue\Widgets;

use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Filament\Concerns\HasDashboardHeadingIcon;
use App\Modules\Admin\Services\QueueMetrics;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\App;
use Illuminate\Support\HtmlString;
use Override;

/**
 * A line of the jobs the queue processed per minute at each snapshot `horizon:snapshot` saves every five minutes, in
 * the dashboard's style, from `QueueMetrics::throughputSeries()`. Horizon keeps the last snapshots only
 * (`horizon.metrics.trim_snapshots.queue`), so the line covers a few hours. Without snapshots, or when Horizon's Redis
 * does not answer, it shows its empty state.
 *
 * The line breaks where the series has an empty point, and a gray column labelled "no data" fills that gap from a
 * second dataset on its own hidden axis. The first point of a new day carries the short date under its time and a
 * stronger grid line. Every text comes from the server.
 *
 * @phpstan-type ChartDataset array{label: string, data: list<float|int|null>, borderColor: string, backgroundColor: string, spanGaps?: bool, type?: string, yAxisID: string, barPercentage?: float, categoryPercentage?: float, isGap?: bool}
 */
class QueueThroughputChart extends ChartWidget
{
    use HasDashboardHeadingIcon;

    private const string LINE_COLOR = '#0ea5e9';

    private const string GAP_COLOR = 'rgba(148, 163, 184, 0.18)';

    private const string DAY_LINE_COLOR = 'rgba(100, 116, 139, 0.6)';

    #[Override]
    protected static bool $isLazy = false;

    #[Override]
    protected int|string|array $columnSpan = 'full';

    #[Override]
    protected ?string $maxHeight = '280px';

    #[Override]
    protected ?string $pollingInterval = null;

    /**
     * @var list<array{at: CarbonImmutable, jobsPerMinute: float|null, startsDay: bool}>|null
     */
    private ?array $throughputSeries = null;

    #[Override]
    public static function canView(): bool
    {
        $authenticatedUser = Filament::auth()->user();

        return $authenticatedUser instanceof User
            && $authenticatedUser->can(AdminPermission::AdminMonitoringView->value);
    }

    #[Override]
    public function getHeading(): HtmlString
    {
        return self::dashboardHeading(
            TranslatedText::of('admin/queue.throughput_chart.heading'),
            Heroicon::OutlinedBolt,
        );
    }

    #[Override]
    public function getDescription(): string
    {
        return TranslatedText::of('admin/queue.throughput_chart.gaps_description');
    }

    public function getEmptyStateHeading(): string
    {
        return TranslatedText::of('admin/queue.throughput_chart.empty');
    }

    /**
     * @return array{}|array{datasets: list<ChartDataset>, labels: list<string|list<string>>}
     */
    #[Override]
    protected function getData(): array
    {
        $throughputSeries = $this->throughputSeries();

        if ($throughputSeries === []) {
            return [];
        }

        $timezone = config()->string('app.timezone');
        $datasets = [[
            'label' => TranslatedText::of('admin/queue.throughput_chart.dataset'),
            'data' => array_column($throughputSeries, 'jobsPerMinute'),
            'borderColor' => self::LINE_COLOR,
            'backgroundColor' => self::LINE_COLOR,
            'spanGaps' => false,
            'yAxisID' => 'y',
        ]];

        if (array_any($throughputSeries, static fn (array $point): bool => $point['jobsPerMinute'] === null)) {
            $datasets[] = [
                'type' => 'bar',
                'label' => TranslatedText::of('admin/queue.throughput_chart.no_data'),
                'data' => array_map(static fn (array $point): ?int => $point['jobsPerMinute'] === null ? 1 : null, $throughputSeries),
                'borderColor' => self::GAP_COLOR,
                'backgroundColor' => self::GAP_COLOR,
                'yAxisID' => 'gaps',
                'barPercentage' => 1.0,
                'categoryPercentage' => 1.0,
                'isGap' => true,
            ];
        }

        return [
            'datasets' => $datasets,
            'labels' => array_map(static function (array $point) use ($timezone): string|array {
                $at = $point['at']->setTimezone($timezone);
                $time = $at->format(TranslatedText::of('admin/queue.throughput_chart.time_format'));

                return $point['startsDay']
                    ? [$time, $at->translatedFormat(TranslatedText::of('admin/queue.throughput_chart.day_format'))]
                    : $time;
            }, $throughputSeries),
        ];
    }

    /**
     * The chart's options with its callbacks: the gap column stays out of the legend, the tooltip leaves out the
     * points without a value and says only "no data" over a gap, the axis prints the jobs per minute with their unit in the panel's language, and the grid line of each
     * new day is stronger. Filament prints the script inside an HTML attribute, so the options go as base64 of their
     * JSON: no quote can end the attribute and no text is written into the script.
     */
    #[Override]
    protected function getOptions(): RawJs
    {
        $options = base64_encode(json_encode($this->chartOptions(), JSON_THROW_ON_ERROR));

        return RawJs::make(<<<JS
            (() => {
                const options = JSON.parse(new TextDecoder().decode(Uint8Array.from(atob('{$options}'), (character) => character.charCodeAt(0))));
                const numberFormat = new Intl.NumberFormat(options.locale);
                const dayStarts = new Set(options.dayStartIndices);
                const gridColor = options.scales.x.grid.dayColor;
                options.plugins.legend = { labels: { filter: (item, data) => ! data.datasets[item.datasetIndex].isGap } };
                options.plugins.tooltip.filter = (item) => item.raw !== null && item.raw !== undefined;
                options.plugins.tooltip.callbacks = {
                    label: (context) => context.dataset.isGap ? context.dataset.label : context.dataset.label + ': ' + context.formattedValue,
                };
                options.scales.y.ticks = { callback: (value) => options.axisUnit.replace(':count', numberFormat.format(value)) };
                options.scales.x.grid.color = (context) => dayStarts.has(context.index) ? gridColor : undefined;
                options.scales.x.grid.lineWidth = (context) => dayStarts.has(context.index) ? 2 : 1;

                return options;
            })()
        JS);
    }

    /**
     * The options the script completes: the panel's language, the unit of the axis, which points start a day, and the
     * hidden axis of the gap column, which always fills the chart's height. That axis says it is vertical: without a
     * gap no dataset uses it, and Chart.js cannot tell the direction of an unused axis from its id.
     *
     * @return array{locale: string, axisUnit: string, dayStartIndices: list<int>, interaction: array<string, mixed>, plugins: array<string, mixed>, scales: array<string, mixed>}
     */
    protected function chartOptions(): array
    {
        $dayStartIndices = [];

        foreach ($this->throughputSeries() as $index => $point) {
            if ($point['startsDay']) {
                $dayStartIndices[] = $index;
            }
        }

        return [
            'locale' => App::getLocale(),
            'axisUnit' => TranslatedText::of('admin/queue.throughput_chart.axis_unit'),
            'dayStartIndices' => $dayStartIndices,
            'interaction' => ['mode' => 'index', 'intersect' => false],
            'plugins' => [
                'tooltip' => ['mode' => 'index', 'intersect' => false],
            ],
            'scales' => [
                'x' => ['grid' => ['dayColor' => self::DAY_LINE_COLOR]],
                'y' => ['beginAtZero' => true],
                'gaps' => ['axis' => 'y', 'display' => false, 'min' => 0, 'max' => 1],
            ],
        ];
    }

    /**
     * The series from Horizon, read once per request for the data and the options.
     *
     * @return list<array{at: CarbonImmutable, jobsPerMinute: float|null, startsDay: bool}>
     */
    private function throughputSeries(): array
    {
        return $this->throughputSeries ??= resolve(QueueMetrics::class)->throughputSeries();
    }

    #[Override]
    protected function getType(): string
    {
        return 'line';
    }
}
