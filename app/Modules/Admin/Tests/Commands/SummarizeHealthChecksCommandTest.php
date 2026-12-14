<?php

declare(strict_types=1);

use App\Modules\Admin\Models\HealthCheckDailySummary;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Spatie\Health\Models\HealthCheckResultHistoryItem;

/**
 * Store a run of a health check in the history at the given time.
 *
 * @param  array<string, mixed>  $meta
 */
function storeHealthHistoryRun(string $checkName, string $status, array $meta, string $createdAt): void
{
    $historyItem = new HealthCheckResultHistoryItem;
    $historyItem->forceFill([
        'check_name' => $checkName,
        'check_label' => $checkName,
        'status' => $status,
        'notification_message' => '',
        'short_summary' => '',
        'meta' => $meta,
        'ended_at' => $createdAt,
        'batch' => (string) Str::uuid(),
        'created_at' => $createdAt,
        'updated_at' => $createdAt,
    ])->save();
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 03:40:00'));
});

it('summarizes yesterday by default with the status counts and the measurement values', function (): void {
    storeHealthHistoryRun('UsedDiskSpace', 'ok', ['disk_space_used_percentage' => 60], '2026-12-13 00:00:00');
    storeHealthHistoryRun('UsedDiskSpace', 'ok', ['disk_space_used_percentage' => 65], '2026-12-13 12:00:00');
    storeHealthHistoryRun('UsedDiskSpace', 'warning', ['disk_space_used_percentage' => 72], '2026-12-13 18:00:00');
    storeHealthHistoryRun('UsedDiskSpace', 'ok', ['disk_space_used_percentage' => 62], '2026-12-13 23:59:59');
    storeHealthHistoryRun('UsedDiskSpace', 'ok', ['disk_space_used_percentage' => 99], '2026-12-14 00:00:00');
    storeHealthHistoryRun('UsedDiskSpace', 'ok', ['disk_space_used_percentage' => 10], '2026-12-12 23:59:59');
    storeHealthHistoryRun('Database', 'failed', [], '2026-12-13 08:00:00');

    expect(Artisan::call('health:summarize-daily'))->toBe(0)
        ->and(Artisan::output())->toContain('Summarized 2 health checks for 2026-12-13.');

    $summaries = HealthCheckDailySummary::query()->get()->keyBy('check_name');
    $diskSummary = $summaries->get('UsedDiskSpace');
    $databaseSummary = $summaries->get('Database');

    expect($summaries)->toHaveCount(2)
        ->and($diskSummary?->date->toDateString())->toBe('2026-12-13')
        ->and($diskSummary?->status_counts)->toEqual(['ok' => 3, 'warning' => 1])
        ->and($diskSummary?->measurements)->toEqual(['disk_space_used_percentage' => ['min' => 60, 'max' => 72, 'last' => 62]])
        ->and($databaseSummary?->status_counts)->toEqual(['failed' => 1])
        ->and($databaseSummary?->measurements)->toBe([]);
});

it('summarizes the given day and replaces its summary when it runs again', function (): void {
    storeHealthHistoryRun('RedisMemoryUsage', 'ok', ['memory_usage' => 100.5], '2026-12-10 10:00:00');

    Artisan::call('health:summarize-daily', ['--date' => '2026-12-10']);

    storeHealthHistoryRun('RedisMemoryUsage', 'ok', ['memory_usage' => 140.25], '2026-12-10 11:00:00');

    expect(Artisan::call('health:summarize-daily', ['--date' => '2026-12-10']))->toBe(0);

    $healthCheckDailySummary = HealthCheckDailySummary::query()->sole();

    expect($healthCheckDailySummary->status_counts)->toEqual(['ok' => 2])
        ->and($healthCheckDailySummary->measurements)->toEqual(['memory_usage' => ['min' => 100.5, 'max' => 140.25, 'last' => 140.25]]);
});

it('creates no summary for a day without history', function (): void {
    expect(Artisan::call('health:summarize-daily'))->toBe(0)
        ->and(Artisan::output())->toContain('Summarized 0 health checks for 2026-12-13.')
        ->and(HealthCheckDailySummary::query()->count())->toBe(0);
});

it('refuses a date that is not a day', function (string $date): void {
    expect(Artisan::call('health:summarize-daily', ['--date' => $date]))->toBe(1)
        ->and(Artisan::output())->toContain('The --date option must be a day written as YYYY-MM-DD.');
})->with(['not a date' => ['yesterday'], 'impossible day' => ['2026-02-30'], 'other format' => ['13/12/2026']]);
