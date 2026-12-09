<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Concerns;

use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use UnexpectedValueException;

/**
 * The periods of the dashboard charts (7, 30 or 90 days, or 12 months) and their buckets: days for 7 and 30 days,
 * weeks for 90 days and months for 12 months. An unknown filter falls back to 30 days.
 */
trait BuildsChartDateRanges
{
    public const string FILTER_7_DAYS = '7_days';

    public const string FILTER_30_DAYS = '30_days';

    public const string FILTER_90_DAYS = '90_days';

    public const string FILTER_12_MONTHS = '12_months';

    /**
     * The period filters with their translated labels.
     *
     * @return array<string, string>
     */
    protected function chartFilters(): array
    {
        return [
            self::FILTER_7_DAYS => TranslatedText::of('admin/dashboard.chart_filters.7_days'),
            self::FILTER_30_DAYS => TranslatedText::of('admin/dashboard.chart_filters.30_days'),
            self::FILTER_90_DAYS => TranslatedText::of('admin/dashboard.chart_filters.90_days'),
            self::FILTER_12_MONTHS => TranslatedText::of('admin/dashboard.chart_filters.12_months'),
        ];
    }

    /**
     * The first and last moment of the period that ends today, and how its days are grouped.
     *
     * @return array{start: CarbonImmutable, end: CarbonImmutable, granularity: 'daily'|'weekly'|'monthly'}
     */
    protected function chartRange(?string $filter): array
    {
        $today = CarbonImmutable::now()->startOfDay();
        $end = $today->endOfDay();

        return match ($filter) {
            self::FILTER_7_DAYS => [
                'start' => $today->subDays(6),
                'end' => $end,
                'granularity' => 'daily',
            ],
            self::FILTER_90_DAYS => [
                'start' => $today->subDays(89),
                'end' => $end,
                'granularity' => 'weekly',
            ],
            self::FILTER_12_MONTHS => [
                'start' => $today->startOfMonth()->subMonths(11),
                'end' => $end,
                'granularity' => 'monthly',
            ],
            default => [
                'start' => $today->subDays(29),
                'end' => $end,
                'granularity' => 'daily',
            ],
        };
    }

    /**
     * The buckets of the period, oldest first: their key is the date the bucket starts on, and their label is that
     * date in the current language.
     *
     * @param  'daily'|'weekly'|'monthly'  $granularity
     * @return list<array{key: string, label: string}>
     */
    protected function chartBuckets(CarbonImmutable $start, CarbonImmutable $end, string $granularity): array
    {
        $bucket = $this->bucketStart($start, $granularity);
        $lastBucket = $this->bucketStart($end, $granularity);

        $dateFormat = TranslatedText::of('admin/dashboard.chart_date_formats.'.($granularity === 'monthly' ? 'month' : 'day'));
        $buckets = [];

        while ($bucket->getTimestamp() <= $lastBucket->getTimestamp()) {
            $buckets[] = [
                'key' => $bucket->toDateString(),
                'label' => $bucket->translatedFormat($dateFormat),
            ];

            $bucket = match ($granularity) {
                'daily' => $bucket->addDay(),
                'weekly' => $bucket->addWeek(),
                'monthly' => $bucket->addMonth(),
            };
        }

        return $buckets;
    }

    /**
     * The total of each bucket, in the order of the buckets, from counts keyed by day (`Y-m-d`). A day outside the
     * buckets does not count.
     *
     * @template TCount
     *
     * @param  Collection<array-key, TCount>  $countsByDate
     * @param  'daily'|'weekly'|'monthly'  $granularity
     * @param  list<array{key: string, label: string}>  $buckets
     * @return list<int>
     */
    protected function bucketCounts(Collection $countsByDate, string $granularity, array $buckets): array
    {
        $bucketCounts = array_fill_keys(array_column($buckets, 'key'), 0);

        foreach ($countsByDate as $date => $count) {
            throw_if(! \is_string($date)
                || (! \is_int($count) && (! \is_string($count) || ! ctype_digit($count))), UnexpectedValueException::class, 'The chart aggregate returned an invalid value.');

            $bucketKey = $this->bucketStart(CarbonImmutable::parse($date), $granularity)->toDateString();

            if (isset($bucketCounts[$bucketKey])) {
                $bucketCounts[$bucketKey] += (int) $count;
            }
        }

        return array_values($bucketCounts);
    }

    /**
     * @param  'daily'|'weekly'|'monthly'  $granularity
     */
    private function bucketStart(CarbonImmutable $date, string $granularity): CarbonImmutable
    {
        return match ($granularity) {
            'daily' => $date->startOfDay(),
            'weekly' => $date->startOfWeek(),
            'monthly' => $date->startOfMonth(),
        };
    }
}
