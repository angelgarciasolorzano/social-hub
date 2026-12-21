<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\Health\Widgets;

use App\Modules\Admin\Data\HealthCheckMeasurementData;
use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Filament\Concerns\HasDashboardHeadingIcon;
use App\Modules\Admin\Filament\Pages\Health\Pages\ViewHealthCheck;
use App\Modules\Admin\Services\HealthCheckHistory;
use App\Modules\Admin\Services\HealthCheckMeasurements;
use App\Modules\Admin\Services\HealthCheckTrends;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\App;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Number;
use Livewire\Attributes\Locked;
use Override;
use Spatie\Health\Models\HealthCheckResultHistoryItem;

/**
 * The growth of one health check's measurements over the last 7, 30 or 90 days, in the dashboard's style: one line
 * per measurement (one per table on the table size check) from `HealthCheckTrends::series()`, over every hour (up to
 * 7 days) or day between its first and last value, so a time without a value cuts the line. The axis fits the values;
 * the failure limit of a measurement is a dashed line of its own color only when the measurement passes half of it,
 * and the description says the limit in words when it is farther. The measurements and their limits are those of
 * the check's latest run. A check that measures nothing, or has no value in the period, shows the chart's empty
 * state. Hovering anywhere over a time shows a tooltip with the value of each measurement and the share of its
 * failure limit it reaches, written by the server; the limit lines stay out of it. The check's name is locked.
 *
 * @phpstan-import-type TrendPoint from HealthCheckTrends
 *
 * @phpstan-type ChartDataset array{label: string, data: list<float|null>, borderColor: string, backgroundColor: string, borderDash?: list<int>, pointRadius?: int, spanGaps: bool, tooltipLabels?: list<string|null>, isLimit?: bool}
 */
class HealthCheckTrendChart extends ChartWidget
{
    use HasDashboardHeadingIcon;

    /**
     * The periods the filter offers, in days; the first one is the default.
     *
     * @var list<int>
     */
    public const array PERIODS = [7, 30, 90];

    /**
     * The line colors, one per measurement in order, repeated when there are more measurements. None is the color of
     * the limits.
     *
     * @var list<string>
     */
    private const array LINE_COLORS = ['#0ea5e9', '#f59e0b', '#8b5cf6', '#10b981', '#64748b', '#ec4899'];

    /**
     * The color of every failure limit line.
     */
    private const string LIMIT_COLOR = '#ef4444';

    /**
     * The share of its limit a measurement must pass for the limit to be drawn; below it the limit would flatten the
     * line, so the description gives it instead.
     */
    private const float DRAWN_LIMIT_SHARE = 0.5;

    /**
     * The dash of the failure limit lines.
     *
     * @var list<int>
     */
    private const array LIMIT_DASH = [6, 4];

    #[Locked]
    public string $checkName;

    /**
     * @var list<HealthCheckMeasurementData>|null
     */
    private ?array $measurementsCache = null;

    /**
     * @var array<string, list<TrendPoint>>|null
     */
    private ?array $seriesCache = null;

    #[Override]
    public ?string $filter = '7';

    #[Override]
    protected static bool $isLazy = false;

    #[Override]
    protected int|string|array $columnSpan = 'full';

    #[Override]
    protected ?string $maxHeight = '320px';

    #[Override]
    protected ?string $pollingInterval = null;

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
            TranslatedText::of('admin/health.detail.trends.heading'),
            Heroicon::OutlinedArrowTrendingUp,
        );
    }

    /**
     * What the chart shows and, when a failure limit is too far to be drawn, that limit in words: its value with a
     * single measurement, or a general sentence with several.
     */
    #[Override]
    public function getDescription(): string
    {
        $description = TranslatedText::of('admin/health.detail.trends.explanation');
        $measurements = $this->chartMeasurements();
        $farLimits = array_filter($measurements, fn (HealthCheckMeasurementData $healthCheckMeasurementData): bool => $healthCheckMeasurementData->failureAt !== null && ! $this->drawsLimitOf($healthCheckMeasurementData));

        if ($farLimits === []) {
            return $description;
        }

        $farLimit = array_first($farLimits);

        return $description.' '.(\count($measurements) === 1 && $farLimit->failureAt !== null
            ? TranslatedText::of('admin/health.detail.trends.limit_far', ['limit' => ViewHealthCheck::formatMeasurementValue($farLimit->failureAt, $farLimit->unit)])
            : TranslatedText::of('admin/health.detail.trends.limits_far'));
    }

    public function getEmptyStateHeading(): string
    {
        return TranslatedText::of('admin/health.detail.trends.empty');
    }

    /**
     * The days of the chosen filter, or the default period when the request asked for any other.
     */
    public function chartDays(): int
    {
        $days = (int) $this->filter;

        return \in_array($days, self::PERIODS, true) ? $days : self::PERIODS[0];
    }

    /**
     * The periods in days, with their labels.
     *
     * @return array<int, string>
     */
    #[Override]
    protected function getFilters(): array
    {
        $filters = [];

        foreach (self::PERIODS as $days) {
            $filters[$days] = TranslatedText::of("admin/health.detail.periods.last_{$days}_days");
        }

        return $filters;
    }

    /**
     * One line per measurement with a value in the period, then the dashed limit lines of the measurements close to
     * them, over every hour (up to 7 days) or day between the first and the last value; a time without a value leaves a
     * gap that cuts the line.
     *
     * @return array{}|array{datasets: list<ChartDataset>, labels: list<string>}
     */
    #[Override]
    protected function getData(): array
    {
        $measurements = $this->chartMeasurements();

        if ($measurements === []) {
            return [];
        }

        $series = $this->chartSeries();
        $byHour = $this->chartDays() <= HealthCheckTrends::HISTORY_DAYS;
        $times = $this->chartTimes($measurements, $series, $byHour);
        $lines = [];
        $limitLines = [];
        $hasSeveralMeasurements = \count($measurements) > 1;

        foreach ($measurements as $index => $measurement) {
            $color = self::LINE_COLORS[$index % \count(self::LINE_COLORS)];
            $label = TranslatedText::of($measurement->label, ['table' => (string) $measurement->subject]);
            $valuesByTime = [];

            foreach ($series[$measurement->key] ?? [] as $point) {
                $valuesByTime[$point['at']->getTimestamp()] = $point['value'];
            }

            $values = array_map(static fn (CarbonImmutable $time): ?float => $valuesByTime[$time->getTimestamp()] ?? null, $times);

            $lines[] = [
                'label' => $label,
                'data' => $values,
                'borderColor' => $color,
                'backgroundColor' => $color,
                'spanGaps' => false,
                'tooltipLabels' => array_map(fn (?float $value): ?string => $value === null ? null : $this->tooltipLabel($label, $value, $measurement), $values),
            ];

            if ($measurement->failureAt !== null && $this->drawsLimitOf($measurement)) {
                $limitLines[] = [
                    'label' => $hasSeveralMeasurements
                        ? TranslatedText::of('admin/health.detail.trends.failure_limit_of', ['measurement' => $label])
                        : TranslatedText::of('admin/health.detail.trends.failure_limit'),
                    'data' => array_fill(0, \count($times), $measurement->failureAt),
                    'borderColor' => self::LIMIT_COLOR,
                    'backgroundColor' => self::LIMIT_COLOR,
                    'borderDash' => self::LIMIT_DASH,
                    'pointRadius' => 0,
                    'spanGaps' => true,
                    'isLimit' => true,
                ];
            }
        }

        $dayFormat = TranslatedText::of('admin/dashboard.chart_date_formats.day');
        $labelFormat = $byHour ? $dayFormat.', H:i' : $dayFormat;

        return [
            'datasets' => [...$lines, ...$limitLines],
            'labels' => array_map(static fn (CarbonImmutable $time): string => $time->translatedFormat($labelFormat), $times),
        ];
    }

    /**
     * The chart's options with two callbacks of its tooltip: one leaves the limit lines out and the other prints the
     * text the server wrote for each point. Filament prints the script inside an HTML attribute, so the options go as
     * base64 of their JSON: no quote can end the attribute and no text is written into the script.
     */
    #[Override]
    protected function getOptions(): RawJs
    {
        $options = base64_encode(json_encode($this->chartOptions(), JSON_THROW_ON_ERROR));

        return RawJs::make(<<<JS
            (() => {
                const options = JSON.parse(new TextDecoder().decode(Uint8Array.from(atob('{$options}'), (character) => character.charCodeAt(0))));
                options.plugins.tooltip.filter = (item) => ! item.dataset.isLimit;
                options.plugins.tooltip.callbacks = {
                    label: (context) => context.dataset.tooltipLabels?.[context.dataIndex] ?? context.formattedValue,
                };

                return options;
            })()
        JS);
    }

    /**
     * The numbers in the panel's language and, when every measurement shares one, the unit on the axis, which fits the
     * values instead of starting at zero. The tooltip shows for any point of the time under the pointer, every
     * measurement at once.
     *
     * @return array<string, mixed>
     */
    protected function chartOptions(): array
    {
        $units = array_unique(array_map(
            static fn (HealthCheckMeasurementData $healthCheckMeasurementData): string => trim(TranslatedText::of("admin/health.detail.measurements.units.{$healthCheckMeasurementData->unit}", ['value' => ''])),
            $this->chartMeasurements(),
        ));
        $unit = \count($units) === 1 ? array_first($units) : '';

        return [
            'locale' => App::getLocale(),
            'interaction' => ['mode' => 'index', 'intersect' => false],
            'plugins' => ['tooltip' => ['mode' => 'index', 'intersect' => false]],
            'elements' => ['point' => ['hoverRadius' => 5]],
            'scales' => [
                'y' => [
                    'beginAtZero' => false,
                    'title' => ['display' => $unit !== '', 'text' => $unit],
                ],
            ],
        ];
    }

    /**
     * The tooltip text of a point: the measurement, its value with its unit and, with a failure limit, the share of it
     * the value reaches.
     */
    private function tooltipLabel(string $label, float $value, HealthCheckMeasurementData $healthCheckMeasurementData): string
    {
        $text = $label.': '.ViewHealthCheck::formatMeasurementValue($value, $healthCheckMeasurementData->unit);

        if ($healthCheckMeasurementData->failureAt === null || $healthCheckMeasurementData->failureAt <= 0.0) {
            return $text;
        }

        return $text.' · '.TranslatedText::of('admin/health.detail.trends.of_failure_limit', [
            'percentage' => (string) Number::format(round($value / $healthCheckMeasurementData->failureAt * 100), locale: App::getLocale()),
        ]);
    }

    /**
     * The measurements of the latest run with a value in the period; read once per request.
     *
     * @return list<HealthCheckMeasurementData>
     */
    private function chartMeasurements(): array
    {
        if ($this->measurementsCache !== null) {
            return $this->measurementsCache;
        }

        $latest = resolve(HealthCheckHistory::class)->latest($this->checkName);

        if (! $latest instanceof HealthCheckResultHistoryItem) {
            return $this->measurementsCache = [];
        }

        $series = $this->chartSeries();

        return $this->measurementsCache = array_values(array_filter(
            resolve(HealthCheckMeasurements::class)->forResult($this->checkName, $latest->meta),
            static fn (HealthCheckMeasurementData $healthCheckMeasurementData): bool => ($series[$healthCheckMeasurementData->key] ?? []) !== [],
        ));
    }

    /**
     * The points of the check's measurements in the period; read once per request.
     *
     * @return array<string, list<TrendPoint>>
     */
    private function chartSeries(): array
    {
        return $this->seriesCache ??= resolve(HealthCheckTrends::class)->series($this->checkName, $this->chartDays());
    }

    /**
     * Whether the measurement's highest value in the period passes `DRAWN_LIMIT_SHARE` of its failure limit.
     */
    private function drawsLimitOf(HealthCheckMeasurementData $healthCheckMeasurementData): bool
    {
        if ($healthCheckMeasurementData->failureAt === null) {
            return false;
        }

        $values = array_column($this->chartSeries()[$healthCheckMeasurementData->key] ?? [], 'value');

        return $values !== [] && max($values) >= $healthCheckMeasurementData->failureAt * self::DRAWN_LIMIT_SHARE;
    }

    /**
     * Every hour or day from the first to the last value of the measurements, oldest first.
     *
     * @param  list<HealthCheckMeasurementData>  $measurements
     * @param  array<string, list<TrendPoint>>  $series
     * @return list<CarbonImmutable>
     */
    private function chartTimes(array $measurements, array $series, bool $byHour): array
    {
        $timestamps = [];

        foreach ($measurements as $measurement) {
            foreach ($series[$measurement->key] ?? [] as $point) {
                $timestamps[] = $point['at']->getTimestamp();
            }
        }

        if ($timestamps === []) {
            return [];
        }

        $times = [];
        $lastTimestamp = max($timestamps);

        for ($time = CarbonImmutable::createFromTimestamp(min($timestamps), date_default_timezone_get()); $time->getTimestamp() <= $lastTimestamp; $time = $byHour ? $time->addHour() : $time->addDay()) {
            $times[] = $time;
        }

        return $times;
    }

    #[Override]
    protected function getType(): string
    {
        return 'line';
    }
}
