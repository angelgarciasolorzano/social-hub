<?php

declare(strict_types=1);

use App\Modules\Admin\Filament\Concerns\BuildsChartDateRanges;
use Carbon\CarbonImmutable;

/**
 * The concern's methods, through an object that uses it. It is an anonymous class: a named class in a test file
 * would break Composer's PSR-4 autoload map.
 *
 * @return array{
 *     filters: Closure(): array<string, string>,
 *     range: Closure(?string): array{start: CarbonImmutable, end: CarbonImmutable, granularity: 'daily'|'weekly'|'monthly'},
 *     buckets: Closure(CarbonImmutable, CarbonImmutable, 'daily'|'weekly'|'monthly'): list<array{key: string, label: string}>,
 *     counts: Closure(array<array-key, mixed>, 'daily'|'weekly'|'monthly', list<array{key: string, label: string}>): list<int>,
 * }
 */
function chartDateRanges(): array
{
    $chart = new class
    {
        use BuildsChartDateRanges;

        /**
         * @return array<string, string>
         */
        public function filters(): array
        {
            return $this->chartFilters();
        }

        /**
         * @return array{start: CarbonImmutable, end: CarbonImmutable, granularity: 'daily'|'weekly'|'monthly'}
         */
        public function range(?string $filter): array
        {
            return $this->chartRange($filter);
        }

        /**
         * @param  'daily'|'weekly'|'monthly'  $granularity
         * @return list<array{key: string, label: string}>
         */
        public function buckets(CarbonImmutable $start, CarbonImmutable $end, string $granularity): array
        {
            return $this->chartBuckets($start, $end, $granularity);
        }

        /**
         * @param  array<array-key, mixed>  $countsByDate
         * @param  'daily'|'weekly'|'monthly'  $granularity
         * @param  list<array{key: string, label: string}>  $buckets
         * @return list<int>
         */
        public function counts(array $countsByDate, string $granularity, array $buckets): array
        {
            return $this->bucketCounts(collect($countsByDate), $granularity, $buckets);
        }
    };

    return [
        'filters' => $chart->filters(...),
        'range' => $chart->range(...),
        'buckets' => $chart->buckets(...),
        'counts' => $chart->counts(...),
    ];
}

/**
 * The buckets of the period of the given filter.
 *
 * @return list<array{key: string, label: string}>
 */
function chartBucketsFor(?string $filter): array
{
    $range = chartDateRanges()['range']($filter);

    return chartDateRanges()['buckets']($range['start'], $range['end'], $range['granularity']);
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 12:00:00'));
});

it('offers the four periods with their labels', function (): void {
    expect(chartDateRanges()['filters']())->toBe([
        '7_days' => 'Last 7 days',
        '30_days' => 'Last 30 days',
        '90_days' => 'Last 90 days',
        '12_months' => 'Last 12 months',
    ]);
});

it('builds the range and the buckets of each period', function (?string $filter, string $start, string $granularity, int $bucketCount, string $firstLabel, string $lastLabel): void {
    $range = chartDateRanges()['range']($filter);
    $buckets = chartBucketsFor($filter);

    expect($range['start']->toDateTimeString())->toBe($start)
        ->and($range['end']->toDateTimeString())->toBe('2026-06-15 23:59:59')
        ->and($range['granularity'])->toBe($granularity)
        ->and($buckets)->toHaveCount($bucketCount)
        ->and($buckets[0]['label'])->toBe($firstLabel)
        ->and($buckets[$bucketCount - 1]['label'])->toBe($lastLabel);
})->with([
    '7 days, by day' => ['7_days', '2026-06-09 00:00:00', 'daily', 7, 'Jun 9', 'Jun 15'],
    '30 days, by day' => ['30_days', '2026-05-17 00:00:00', 'daily', 30, 'May 17', 'Jun 15'],
    '90 days, by week' => ['90_days', '2026-03-18 00:00:00', 'weekly', 14, 'Mar 16', 'Jun 15'],
    '12 months, by month' => ['12_months', '2025-07-01 00:00:00', 'monthly', 12, 'Jul 2025', 'Jun 2026'],
]);

it('falls back to 30 days for an unknown or missing filter', function (?string $filter): void {
    $range = chartDateRanges()['range']($filter);

    expect($range['start']->toDateString())->toBe('2026-05-17')
        ->and($range['granularity'])->toBe('daily')
        ->and(chartBucketsFor($filter))->toHaveCount(30);
})->with([
    'an unknown filter' => ['untrusted-filter-value'],
    'no filter' => [null],
]);

it('adds the counts of each day to its bucket', function (): void {
    $buckets = chartBucketsFor('7_days');

    $counts = chartDateRanges()['counts']([
        '2026-06-09' => 2,
        '2026-06-12' => '3',
        '2026-06-15' => 1,
    ], 'daily', $buckets);

    expect($counts)->toBe([2, 0, 0, 3, 0, 0, 1]);
});

it('adds the days of a week and of a month to their bucket', function (): void {
    $weeklyCounts = chartDateRanges()['counts']([
        '2026-06-08' => 1,
        '2026-06-14' => 2,
        '2026-06-15' => 4,
    ], 'weekly', chartBucketsFor('90_days'));

    $monthlyCounts = chartDateRanges()['counts']([
        '2025-07-01' => 1,
        '2025-07-31' => 2,
        '2026-06-15' => 5,
    ], 'monthly', chartBucketsFor('12_months'));

    expect(array_slice($weeklyCounts, -2))->toBe([3, 4])
        ->and($monthlyCounts[0])->toBe(3)
        ->and($monthlyCounts[11])->toBe(5)
        ->and(array_sum($monthlyCounts))->toBe(8);
});

it('ignores days outside the buckets', function (): void {
    $counts = chartDateRanges()['counts']([
        '2026-06-08' => 9,
        '2026-06-16' => 9,
        '2026-06-10' => 1,
    ], 'daily', chartBucketsFor('7_days'));

    expect($counts)->toBe([0, 1, 0, 0, 0, 0, 0]);
});

it('rejects a count that is not a whole number', function (mixed $count): void {
    chartDateRanges()['counts'](['2026-06-10' => $count], 'daily', chartBucketsFor('7_days'));
})->with([
    'a decimal' => ['1.5'],
    'a word' => ['many'],
    'null' => [null],
])->throws(UnexpectedValueException::class, 'The chart aggregate returned an invalid value.');
