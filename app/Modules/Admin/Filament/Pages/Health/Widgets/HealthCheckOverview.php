<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\Health\Widgets;

use App\Modules\Admin\Data\HealthCheckMeasurementData;
use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Filament\Concerns\DrawsTrendLines;
use App\Modules\Admin\Filament\Pages\Health\Pages\ViewHealthCheck;
use App\Modules\Admin\Filament\Widgets\KeyIndicatorsWidget;
use App\Modules\Admin\Services\HealthCheckHistory;
use App\Modules\Admin\Services\HealthCheckMeasurements;
use App\Modules\Admin\Services\HealthCheckTrends;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Number;
use Livewire\Attributes\Locked;
use Override;
use Spatie\Health\Models\HealthCheckResultHistoryItem;

/**
 * The indicator cards of one health check's detail page, in the dashboard's style: the share of OK runs over the
 * last 24 hours and 7 days, then, for a check that measures something, its measurement closest to its limit with
 * its last 7 days, and in how many days it reaches its failure limit at the pace of the last 30 days. A check that
 * measures nothing shows only the two uptime cards; a period without runs shows '—'. The check's name is locked.
 *
 * @phpstan-import-type Indicator from KeyIndicatorsWidget
 * @phpstan-import-type IndicatorFooter from KeyIndicatorsWidget
 */
class HealthCheckOverview extends Widget
{
    use DrawsTrendLines;

    /**
     * The days of history the measurement card's line draws.
     */
    public const int TREND_DAYS = 7;

    /**
     * The days of history the projection reads.
     */
    public const int PROJECTION_DAYS = 30;

    /**
     * The uptime, in percent, from which a card shows as healthy; below `WARNING_UPTIME` it shows as failing.
     */
    private const float HEALTHY_UPTIME = 99.0;

    private const float WARNING_UPTIME = 95.0;

    #[Override]
    protected static bool $isLazy = false;

    #[Override]
    protected int|string|array $columnSpan = 'full';

    #[Override]
    protected string $view = 'admin::filament.health.health-check-overview';

    #[Locked]
    public string $checkName;

    #[Override]
    public static function canView(): bool
    {
        $authenticatedUser = Filament::auth()->user();

        return $authenticatedUser instanceof User
            && $authenticatedUser->can(AdminPermission::AdminMonitoringView->value);
    }

    /**
     * The cards, in the order the page shows them.
     *
     * @return list<Indicator>
     */
    public function getIndicators(): array
    {
        $healthCheckHistory = resolve(HealthCheckHistory::class);

        $indicators = [
            $this->uptimeIndicator('uptime_24_hours', $healthCheckHistory->uptimePercentage($this->checkName, 24)),
            $this->uptimeIndicator('uptime_7_days', $healthCheckHistory->uptimePercentage($this->checkName, self::TREND_DAYS * 24)),
        ];

        $mainMeasurement = $this->mainMeasurement($healthCheckHistory->latest($this->checkName));

        if (! $mainMeasurement instanceof HealthCheckMeasurementData) {
            return $indicators;
        }

        $healthCheckTrends = resolve(HealthCheckTrends::class);
        $trend = array_map(
            static fn (array $point): float => $point['value'],
            $healthCheckTrends->series($this->checkName, self::TREND_DAYS)[$mainMeasurement->key] ?? [],
        );
        $projection = $healthCheckTrends->projection(
            $mainMeasurement,
            $healthCheckTrends->series($this->checkName, self::PROJECTION_DAYS)[$mainMeasurement->key] ?? [],
        );

        $indicators[] = $this->measurementIndicator($mainMeasurement, \count($trend) > 1 ? $trend : null);
        $indicators[] = $this->projectionIndicator($projection);

        return $indicators;
    }

    /**
     * The measurement of the latest run that uses the largest share of its limit, or the first one when none has a
     * limit; null when the check measures nothing or has not run.
     */
    private function mainMeasurement(?HealthCheckResultHistoryItem $latest): ?HealthCheckMeasurementData
    {
        if (! $latest instanceof HealthCheckResultHistoryItem) {
            return null;
        }

        $measurements = resolve(HealthCheckMeasurements::class)->forResult($this->checkName, $latest->meta);

        if ($measurements === []) {
            return null;
        }

        usort(
            $measurements,
            static fn (HealthCheckMeasurementData $first, HealthCheckMeasurementData $second): int => ($second->usedRatio() ?? -1.0) <=> ($first->usedRatio() ?? -1.0),
        );

        return $measurements[0];
    }

    /**
     * @return Indicator
     */
    private function uptimeIndicator(string $key, ?float $uptimePercentage): array
    {
        if ($uptimePercentage === null) {
            return $this->indicator($key, Heroicon::OutlinedSignal, TranslatedText::of('admin/monitoring.scheduled_tasks.detail.statistics.empty'), TranslatedText::of('admin/monitoring.health.detail.overview.uptime_description'), [
                'text' => TranslatedText::of('admin/monitoring.health.detail.overview.no_runs'),
                'tone' => 'gray',
                'icon' => Heroicon::OutlinedMinusCircle,
            ]);
        }

        $formattedPercentage = Number::percentage($uptimePercentage, maxPrecision: 1, locale: App::getLocale());
        $tone = match (true) {
            $uptimePercentage >= self::HEALTHY_UPTIME => 'success',
            $uptimePercentage >= self::WARNING_UPTIME => 'warning',
            default => 'danger',
        };

        return $this->indicator(
            $key,
            Heroicon::OutlinedSignal,
            \is_string($formattedPercentage) ? $formattedPercentage : $uptimePercentage.'%',
            TranslatedText::of('admin/monitoring.health.detail.overview.uptime_description'),
            [
                'text' => TranslatedText::of($uptimePercentage >= 100.0
                    ? 'admin/monitoring.health.detail.overview.all_runs_ok'
                    : 'admin/monitoring.health.detail.overview.some_runs_failed'),
                'tone' => $tone,
                'icon' => $tone === 'success' ? Heroicon::OutlinedCheckCircle : Heroicon::OutlinedExclamationTriangle,
            ],
        );
    }

    /**
     * @param  list<float>|null  $trend
     * @return Indicator
     */
    private function measurementIndicator(HealthCheckMeasurementData $healthCheckMeasurementData, ?array $trend): array
    {
        $isFailing = $healthCheckMeasurementData->failureAt !== null && $healthCheckMeasurementData->value >= $healthCheckMeasurementData->failureAt;
        $isWarning = $healthCheckMeasurementData->warningAt !== null && $healthCheckMeasurementData->value >= $healthCheckMeasurementData->warningAt;
        $limitText = $healthCheckMeasurementData->failureAt === null
            ? TranslatedText::of('admin/monitoring.health.detail.measurements.no_limit')
            : TranslatedText::of('admin/monitoring.health.detail.measurements.failure_at', [
                'value' => ViewHealthCheck::formatMeasurementValue($healthCheckMeasurementData->failureAt, $healthCheckMeasurementData->unit),
            ]);

        return $this->indicator(
            'main_measurement',
            Heroicon::OutlinedScale,
            ViewHealthCheck::formatMeasurementValue($healthCheckMeasurementData->value, $healthCheckMeasurementData->unit),
            TranslatedText::of($healthCheckMeasurementData->label, ['table' => (string) $healthCheckMeasurementData->subject]),
            [
                'text' => $limitText,
                'tone' => $isFailing ? 'danger' : ($isWarning ? 'warning' : 'gray'),
                'icon' => $isFailing || $isWarning ? Heroicon::OutlinedExclamationTriangle : Heroicon::OutlinedArrowTrendingUp,
            ],
            $trend,
        );
    }

    /**
     * In how many days the main measurement reaches its failure limit: now, a number of days, or '—' when it does not
     * grow.
     *
     * @return Indicator
     */
    private function projectionIndicator(?int $projectionInDays): array
    {
        [$value, $footerKey, $tone] = match (true) {
            $projectionInDays === null => [TranslatedText::of('admin/monitoring.scheduled_tasks.detail.statistics.empty'), 'no_growth', 'gray'],
            $projectionInDays === 0 => [TranslatedText::of('admin/monitoring.health.detail.overview.now'), 'at_limit', 'danger'],
            default => [trans_choice('admin/monitoring.health.detail.overview.days_to_limit', $projectionInDays, ['count' => $projectionInDays]), 'until_limit', 'warning'],
        };

        return $this->indicator(
            'projection',
            Heroicon::OutlinedCalendarDays,
            $value,
            TranslatedText::of('admin/monitoring.health.detail.overview.projection_description'),
            [
                'text' => TranslatedText::of("admin/monitoring.health.detail.overview.{$footerKey}"),
                'tone' => $tone,
                'icon' => $projectionInDays === null ? Heroicon::OutlinedCheckCircle : Heroicon::OutlinedClock,
            ],
        );
    }

    /**
     * One card in the shape the dashboard's indicator card expects.
     *
     * @param  IndicatorFooter  $footer
     * @param  list<float>|null  $trend
     * @return Indicator
     */
    private function indicator(string $key, Heroicon $icon, string $value, string $caption, array $footer, ?array $trend = null): array
    {
        return [
            'key' => $key,
            'label' => TranslatedText::of("admin/monitoring.health.detail.overview.{$key}"),
            'icon' => $icon,
            'value' => $value,
            'caption' => $caption,
            'url' => null,
            'trend' => $trend,
            'trendPoints' => $trend === null ? null : self::trendPoints($trend),
            'footer' => $footer,
            'actionLabel' => null,
        ];
    }
}
