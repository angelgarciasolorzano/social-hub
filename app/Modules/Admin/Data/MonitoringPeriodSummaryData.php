<?php

declare(strict_types=1);

namespace App\Modules\Admin\Data;

use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\Admin\Services\HealthCheckTrends;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/**
 * How the system did between two days, both included. Nothing is translated or formatted here: whoever shows it does
 * so in its own language. A list is empty, and a date null, when there is no data for it.
 *
 * `healthCheckAvailability` is each check's share of OK runs (0 to 100) keyed by check name, `incidents` goes newest
 * first, `taskFailures` is how many times each task failed keyed by task name, and `databaseSizes` is in gigabytes,
 * oldest first. The incidents carry the stored message of their check or task, which must not leave the panel.
 *
 * @phpstan-import-type TrendPoint from HealthCheckTrends
 */
final class MonitoringPeriodSummaryData extends Data
{
    /**
     * @param  array<string, float>  $healthCheckAvailability
     * @param  list<MonitoringIncident>  $incidents
     * @param  array<string, int>  $taskFailures
     * @param  list<TrendPoint>  $databaseSizes
     */
    public function __construct(
        public CarbonImmutable $firstDay,
        public CarbonImmutable $lastDay,
        public array $healthCheckAvailability,
        public array $incidents,
        public array $taskFailures,
        public array $databaseSizes,
        public ?CarbonImmutable $newestBackupAt,
    ) {}
}
