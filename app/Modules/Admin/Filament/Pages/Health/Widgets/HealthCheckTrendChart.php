<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\Health\Widgets;

use App\Modules\Admin\Data\HealthCheckMeasurementData;
use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Filament\Concerns\HasDashboardHeadingIcon;
use App\Modules\Admin\Services\HealthCheckHistory;
use App\Modules\Admin\Services\HealthCheckMeasurements;
use App\Modules\Admin\Services\HealthCheckTrends;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Locked;
use Override;
use Spatie\Health\Models\HealthCheckResultHistoryItem;

/**
 * The growth of one health check's measurements over the last 7, 30 or 90 days, in the dashboard's style: one line
 * per measurement (one per table on the table size check) from `HealthCheckTrends::series()`, each with a dashed
 * line of its failure limit when it has one. The measurements and their limits are those of the check's latest
 * run. A check that measures nothing, or has no value in the period, shows the chart's empty state. The check's
 * name is locked.
 *
 * @phpstan-import-type TrendPoint from HealthCheckTrends
 *
 * @phpstan-type ChartDataset array{label: string, data: list<float|null>, borderColor: string, backgroundColor: string, borderDash?: list<int>, pointRadius?: int, spanGaps: bool}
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
     * The line colors, one per measurement in order, repeated when there are more measurements.
     *
     * @var list<string>
     */
    private const array LINE_COLORS = ['#0ea5e9', '#f59e0b', '#8b5cf6', '#10b981', '#ef4444', '#64748b'];

    /**
     * The dash of the failure limit lines.
     *
     * @var list<int>
     */
    private const array LIMIT_DASH = [6, 4];

    #[Locked]
    public string $checkName;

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
            TranslatedText::of('admin/monitoring.health.detail.trends.heading'),
            Heroicon::OutlinedArrowTrendingUp,
        );
    }

    #[Override]
    public function getDescription(): string
    {
        return TranslatedText::of('admin/monitoring.health.detail.trends.description');
    }

    public function getEmptyStateHeading(): string
    {
        return TranslatedText::of('admin/monitoring.health.detail.trends.empty');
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
            $filters[$days] = TranslatedText::of("admin/monitoring.health.detail.periods.last_{$days}_days");
        }

        return $filters;
    }

    /**
     * One line per measurement with a value in the period, then the dashed limit lines, over the hours (up to 7 days)
     * or days of the period that have a value; a measurement without a value at a time leaves a gap the line spans.
     *
     * @return array{}|array{datasets: list<ChartDataset>, labels: list<string>}
     */
    #[Override]
    protected function getData(): array
    {
        $latest = resolve(HealthCheckHistory::class)->latest($this->checkName);

        if (! $latest instanceof HealthCheckResultHistoryItem) {
            return [];
        }

        $measurements = resolve(HealthCheckMeasurements::class)->forResult($this->checkName, $latest->meta);
        $days = $this->chartDays();
        $series = resolve(HealthCheckTrends::class)->series($this->checkName, $days);
        $measurements = array_values(array_filter(
            $measurements,
            static fn (HealthCheckMeasurementData $healthCheckMeasurementData): bool => ($series[$healthCheckMeasurementData->key] ?? []) !== [],
        ));

        if ($measurements === []) {
            return [];
        }

        $times = [];

        foreach ($measurements as $measurement) {
            foreach ($series[$measurement->key] as $point) {
                $times[$point['at']->getTimestamp()] = $point['at'];
            }
        }

        ksort($times);

        $lines = [];
        $limitLines = [];
        $hasSeveralMeasurements = \count($measurements) > 1;

        foreach ($measurements as $index => $measurement) {
            $color = self::LINE_COLORS[$index % \count(self::LINE_COLORS)];
            $label = TranslatedText::of($measurement->label, ['table' => (string) $measurement->subject]);
            $valuesByTime = [];

            foreach ($series[$measurement->key] as $point) {
                $valuesByTime[$point['at']->getTimestamp()] = $point['value'];
            }

            $lines[] = [
                'label' => $label,
                'data' => array_map(static fn (int $timestamp): ?float => $valuesByTime[$timestamp] ?? null, array_keys($times)),
                'borderColor' => $color,
                'backgroundColor' => $color,
                'spanGaps' => true,
            ];

            if ($measurement->failureAt !== null) {
                $limitLines[] = [
                    'label' => $hasSeveralMeasurements
                        ? TranslatedText::of('admin/monitoring.health.detail.trends.failure_limit_of', ['measurement' => $label])
                        : TranslatedText::of('admin/monitoring.health.detail.trends.failure_limit'),
                    'data' => array_fill(0, \count($times), $measurement->failureAt),
                    'borderColor' => $color,
                    'backgroundColor' => $color,
                    'borderDash' => self::LIMIT_DASH,
                    'pointRadius' => 0,
                    'spanGaps' => true,
                ];
            }
        }

        $labelFormat = $days <= HealthCheckTrends::HISTORY_DAYS
            ? TranslatedText::of('admin/monitoring.scheduled_tasks.date_format')
            : TranslatedText::of('admin/dashboard.chart_date_formats.day');

        return [
            'datasets' => [...$lines, ...$limitLines],
            'labels' => array_values(array_map(
                static fn (CarbonImmutable $time): string => $time->translatedFormat($labelFormat),
                $times,
            )),
        ];
    }

    #[Override]
    protected function getType(): string
    {
        return 'line';
    }
}
