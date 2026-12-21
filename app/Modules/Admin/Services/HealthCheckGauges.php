<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Data\HealthCheckMeasurementData;
use App\Modules\Admin\Filament\Pages\Health\Pages\ViewHealthCheck;
use App\Support\Translation\TranslatedText;
use Spatie\Health\Models\HealthCheckResultHistoryItem;

/**
 * The measurements of a check's latest run as the shared `gauge` component takes them: the value, its warning and
 * failure limits, when it would reach the failure limit and a color, with every text in the panel's language. The
 * one closest to its limit goes first, and the ones without a limit last.
 *
 * @phpstan-type HealthGaugeValue array{number: float, text: string}
 * @phpstan-type HealthGaugeProjection array{text: string, tone: 'danger'|'warning'|'gray'}
 * @phpstan-type HealthGauge array{
 *     key: string,
 *     label: string,
 *     current: HealthGaugeValue,
 *     limit: HealthGaugeValue|null,
 *     warning: array{number: float, label: string, text: string}|null,
 *     projection: HealthGaugeProjection|null,
 *     tone: 'success'|'warning'|'danger'|'gray',
 * }
 */
final readonly class HealthCheckGauges
{
    /**
     * The days of history the projection reads.
     */
    public const int PROJECTION_DAYS = 30;

    /**
     * A limit reached in this many days or fewer is a warning; a later one is only a fact.
     */
    private const int SOON_DAYS = 30;

    /**
     * Past this many days a straight line says little, so the exact number is not shown.
     */
    private const int FAR_DAYS = 365;

    public function __construct(
        private HealthCheckHistory $healthCheckHistory,
        private HealthCheckMeasurements $healthCheckMeasurements,
        private HealthCheckTrends $healthCheckTrends,
    ) {}

    /**
     * The gauges of the check, or none when it measures nothing or has not run. The history of the projections is
     * read once for all of them, and only when a measurement has a failure limit.
     *
     * @return list<HealthGauge>
     */
    public function forCheck(string $checkName): array
    {
        $latest = $this->healthCheckHistory->latest($checkName);

        if (! $latest instanceof HealthCheckResultHistoryItem) {
            return [];
        }

        $measurements = $this->healthCheckMeasurements->forResult($checkName, $latest->meta);
        usort(
            $measurements,
            static fn (HealthCheckMeasurementData $first, HealthCheckMeasurementData $second): int => ($second->usedRatio() ?? -1.0) <=> ($first->usedRatio() ?? -1.0),
        );

        $hasFailureLimit = array_any($measurements, static fn (HealthCheckMeasurementData $healthCheckMeasurementData): bool => $healthCheckMeasurementData->failureAt !== null);
        $series = $hasFailureLimit ? $this->healthCheckTrends->series($checkName, self::PROJECTION_DAYS) : [];

        return array_map(
            fn (HealthCheckMeasurementData $healthCheckMeasurementData): array => $this->gauge(
                $healthCheckMeasurementData,
                $this->healthCheckTrends->projection($healthCheckMeasurementData, $series[$healthCheckMeasurementData->key] ?? []),
            ),
            $measurements,
        );
    }

    /**
     * @return HealthGauge
     */
    private function gauge(HealthCheckMeasurementData $healthCheckMeasurementData, ?int $projectionInDays): array
    {
        $warning = $this->gaugeValue($healthCheckMeasurementData->warningAt, $healthCheckMeasurementData);

        return [
            'key' => $healthCheckMeasurementData->key,
            'label' => TranslatedText::of($healthCheckMeasurementData->label, ['table' => (string) $healthCheckMeasurementData->subject]),
            'current' => [
                'number' => $healthCheckMeasurementData->value,
                'text' => ViewHealthCheck::formatMeasurementValue($healthCheckMeasurementData->value, $healthCheckMeasurementData->unit),
            ],
            'limit' => $this->gaugeValue($healthCheckMeasurementData->failureAt, $healthCheckMeasurementData),
            'warning' => $warning === null ? null : [...$warning, 'label' => TranslatedText::of('admin/health.detail.gauges.warning')],
            'projection' => $this->projection($projectionInDays),
            'tone' => $this->tone($healthCheckMeasurementData),
        ];
    }

    /**
     * A limit of the measurement with its text, or null when it has none.
     *
     * @return HealthGaugeValue|null
     */
    private function gaugeValue(?float $number, HealthCheckMeasurementData $healthCheckMeasurementData): ?array
    {
        return $number === null
            ? null
            : ['number' => $number, 'text' => ViewHealthCheck::formatMeasurementValue($number, $healthCheckMeasurementData->unit)];
    }

    /**
     * When the measurement reaches its failure limit, or null when it does not grow or there is too little history.
     *
     * @return HealthGaugeProjection|null
     */
    private function projection(?int $days): ?array
    {
        return match (true) {
            $days === null => null,
            $days === 0 => ['text' => TranslatedText::of('admin/health.detail.gauges.projection_reached'), 'tone' => 'danger'],
            $days > self::FAR_DAYS => ['text' => TranslatedText::of('admin/health.detail.gauges.projection_far'), 'tone' => 'gray'],
            default => [
                'text' => trans_choice('admin/health.detail.gauges.projection_days', $days),
                'tone' => $days <= self::SOON_DAYS ? 'warning' : 'gray',
            ],
        };
    }

    /**
     * Red from the failure limit, amber from the warning one, green below them and gray without any limit.
     *
     * @return 'success'|'warning'|'danger'|'gray'
     */
    private function tone(HealthCheckMeasurementData $healthCheckMeasurementData): string
    {
        $value = $healthCheckMeasurementData->value;

        return match (true) {
            $healthCheckMeasurementData->failureAt !== null && $value >= $healthCheckMeasurementData->failureAt => 'danger',
            $healthCheckMeasurementData->warningAt !== null && $value >= $healthCheckMeasurementData->warningAt => 'warning',
            $healthCheckMeasurementData->failureAt === null && $healthCheckMeasurementData->warningAt === null => 'gray',
            default => 'success',
        };
    }
}
