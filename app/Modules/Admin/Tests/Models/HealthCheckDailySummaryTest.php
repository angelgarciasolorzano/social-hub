<?php

declare(strict_types=1);

use App\Modules\Admin\Database\Factories\HealthCheckDailySummaryFactory;
use App\Modules\Admin\Models\HealthCheckDailySummary;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Store the summary of a check on a day.
 */
function storeHealthCheckDailySummary(string $checkName, string $date): HealthCheckDailySummary
{
    return HealthCheckDailySummary::query()->create([
        'check_name' => $checkName,
        'date' => $date,
        'status_counts' => ['ok' => 1430, 'warning' => 10],
        'measurements' => ['disk_space_used_percentage' => ['min' => 60, 'max' => 72.5, 'last' => 71]],
    ]);
}

it('stores the counts and measurements of a check on a day', function (): void {
    storeHealthCheckDailySummary('UsedDiskSpace', '2026-12-13');

    $healthCheckDailySummary = HealthCheckDailySummary::query()->sole();

    expect($healthCheckDailySummary->date->toDateString())->toBe('2026-12-13')
        ->and($healthCheckDailySummary->status_counts)->toBe(['ok' => 1430, 'warning' => 10])
        ->and($healthCheckDailySummary->measurements)->toEqual(['disk_space_used_percentage' => ['min' => 60, 'max' => 72.5, 'last' => 71]]);
});

it('keeps one summary per check and day', function (): void {
    storeHealthCheckDailySummary('UsedDiskSpace', '2026-12-13');
    storeHealthCheckDailySummary('RedisMemoryUsage', '2026-12-13');
    storeHealthCheckDailySummary('UsedDiskSpace', '2026-12-12');

    expect(fn (): HealthCheckDailySummary => storeHealthCheckDailySummary('UsedDiskSpace', '2026-12-13'))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('prunes only the summaries older than the retention', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 03:45:00'));
    storeHealthCheckDailySummary('UsedDiskSpace', '2025-12-13');
    storeHealthCheckDailySummary('UsedDiskSpace', '2025-12-14');
    storeHealthCheckDailySummary('UsedDiskSpace', '2026-12-13');

    $prunableDates = (new HealthCheckDailySummary)->prunable()->get()
        ->map(static fn (HealthCheckDailySummary $healthCheckDailySummary): string => $healthCheckDailySummary->date->toDateString())
        ->all();

    expect($prunableDates)->toBe(['2025-12-13']);
});

it('builds the summary of a check on a day with its factory', function (): void {
    /** @var HealthCheckDailySummaryFactory $healthCheckDailySummaryFactory */
    $healthCheckDailySummaryFactory = HealthCheckDailySummary::factory();

    $healthCheckDailySummary = $healthCheckDailySummaryFactory
        ->forCheckOn('RedisMemoryUsage', CarbonImmutable::parse('2026-12-10'))
        ->withMeasurement('memory_usage', 128.5)
        ->createOne();

    expect($healthCheckDailySummary->check_name)->toBe('RedisMemoryUsage')
        ->and($healthCheckDailySummary->date->toDateString())->toBe('2026-12-10')
        ->and($healthCheckDailySummary->measurements)->toEqual(['memory_usage' => ['min' => 128.5, 'max' => 128.5, 'last' => 128.5]]);
});
