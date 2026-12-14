<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Data\HealthCheckMeasurementData;
use App\Modules\Admin\Models\HealthCheckDailySummary;
use Carbon\CarbonImmutable;
use Spatie\Health\Models\HealthCheckResultHistoryItem;

/**
 * How the measurements of a health check (`HealthCheckMeasurements`) changed over time, for the growth charts of
 * its detail page, and when one would reach its failure limit at that pace. Up to `HISTORY_DAYS` the points come
 * from the health check history, one per hour; longer periods use one point per day, from the daily summaries,
 * with the days the history still holds read from it, so today and yesterday show up before they are summarized.
 * Each point is the highest value of its hour or day.
 *
 * @phpstan-type TrendPoint array{at: CarbonImmutable, value: float}
 */
final readonly class HealthCheckTrends
{
    /**
     * The days the health check history keeps (`config/health.php`), read hour by hour.
     */
    public const int HISTORY_DAYS = 7;

    /**
     * The fewest days of data a projection needs.
     */
    public const int PROJECTION_MINIMUM_DAYS = 3;

    private const int CHUNK_SIZE = 1000;

    private const string HOUR_FORMAT = 'Y-m-d H:00:00';

    public function __construct(private HealthCheckMeasurements $healthCheckMeasurements) {}

    /**
     * The points of each of the check's measurements over the last days, oldest first, keyed by measurement.
     *
     * @return array<string, list<TrendPoint>>
     */
    public function series(string $checkName, int $days): array
    {
        if ($days <= self::HISTORY_DAYS) {
            return $this->points($this->historyMaxima($checkName, CarbonImmutable::now()->subDays($days), self::HOUR_FORMAT));
        }

        $since = CarbonImmutable::today()->subDays($days - 1);
        $dailyMaxima = [];

        $summaries = HealthCheckDailySummary::query()
            ->where('check_name', $checkName)
            ->where('date', '>=', $since->toDateString())
            ->oldest('date')
            ->get();

        foreach ($summaries as $summary) {
            foreach ($summary->measurements as $measurementKey => $values) {
                $dailyMaxima[$measurementKey][$summary->date->toDateString()] = (float) $values['max'];
            }
        }

        $historyMaxima = $this->historyMaxima($checkName, max($since, CarbonImmutable::today()->subDays(self::HISTORY_DAYS)), 'Y-m-d');

        foreach ($historyMaxima as $measurementKey => $maxima) {
            $dailyMaxima[$measurementKey] = array_replace($dailyMaxima[$measurementKey] ?? [], $maxima);
        }

        return $this->points($dailyMaxima);
    }

    /**
     * In how many days the measurement reaches its failure limit if it keeps growing at the pace of the points, from
     * a straight line fitted to the highest value of each day. Zero when it is already at the limit; null when it
     * has no failure limit, fewer than `PROJECTION_MINIMUM_DAYS` days of points, or does not grow.
     *
     * @param  list<TrendPoint>  $points
     */
    public function projection(HealthCheckMeasurementData $healthCheckMeasurementData, array $points): ?int
    {
        $failureAt = $healthCheckMeasurementData->failureAt;

        if ($failureAt === null) {
            return null;
        }

        if ($healthCheckMeasurementData->value >= $failureAt) {
            return 0;
        }

        $dailyMaxima = [];

        foreach ($points as $point) {
            $day = $point['at']->toDateString();
            $dailyMaxima[$day] = max($dailyMaxima[$day] ?? $point['value'], $point['value']);
        }

        if (\count($dailyMaxima) < self::PROJECTION_MINIMUM_DAYS) {
            return null;
        }

        $firstDay = CarbonImmutable::parse(array_key_first($dailyMaxima));
        $dayOffsets = array_map(static fn (string $day): float => $firstDay->diffInDays(CarbonImmutable::parse($day)), array_keys($dailyMaxima));
        $values = array_values($dailyMaxima);
        $slope = $this->slope($dayOffsets, $values);

        if ($slope === null || $slope <= 0.0) {
            return null;
        }

        return (int) ceil(($failureAt - $healthCheckMeasurementData->value) / $slope);
    }

    /**
     * The highest value of each measurement per period (an hour or a day, as `$periodFormat` writes it) in the
     * history since the given time.
     *
     * @return array<string, array<string, float>>
     */
    private function historyMaxima(string $checkName, CarbonImmutable $since, string $periodFormat): array
    {
        $maxima = [];

        $lazyCollection = HealthCheckResultHistoryItem::query()
            ->where('check_name', $checkName)
            ->where('created_at', '>=', $since)
            ->oldest('created_at')
            ->orderBy('id')
            ->select(['id', 'meta', 'created_at'])
            ->lazy(self::CHUNK_SIZE);

        foreach ($lazyCollection as $historyItem) {
            $period = $historyItem->created_at->format($periodFormat);

            foreach ($this->healthCheckMeasurements->forResult($checkName, $historyItem->meta) as $healthCheckMeasurementData) {
                $maxima[$healthCheckMeasurementData->key][$period] = max(
                    $maxima[$healthCheckMeasurementData->key][$period] ?? $healthCheckMeasurementData->value,
                    $healthCheckMeasurementData->value,
                );
            }
        }

        return $maxima;
    }

    /**
     * @param  array<string, array<string, float>>  $maxima
     * @return array<string, list<TrendPoint>>
     */
    private function points(array $maxima): array
    {
        $series = [];

        foreach ($maxima as $measurementKey => $values) {
            ksort($values);

            $series[$measurementKey] = array_map(
                static fn (string $period, float $value): array => ['at' => CarbonImmutable::parse($period), 'value' => $value],
                array_keys($values),
                array_values($values),
            );
        }

        return $series;
    }

    /**
     * The slope of the least squares line through the points, or null when every point shares one x.
     *
     * @param  list<float>  $xValues
     * @param  list<float>  $yValues
     */
    private function slope(array $xValues, array $yValues): ?float
    {
        $count = \count($xValues);
        $meanX = array_sum($xValues) / $count;
        $meanY = array_sum($yValues) / $count;
        $covariance = 0.0;
        $variance = 0.0;

        foreach ($xValues as $index => $xValue) {
            $covariance += ($xValue - $meanX) * ($yValues[$index] - $meanY);
            $variance += ($xValue - $meanX) ** 2;
        }

        return $variance === 0.0 ? null : $covariance / $variance;
    }
}
