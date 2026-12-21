<?php

declare(strict_types=1);

namespace App\Modules\Admin\Data;

use Spatie\LaravelData\Data;

/**
 * How one scheduled task ran over the last days: its runs and failures, the times it was due and
 * never ran, its success rate, how long and how much
 * memory its finished runs took, and its last failure. A figure is null when the period has no run to read it from.
 */
final class ScheduledTaskPeriodStatisticsData extends Data
{
    public function __construct(
        public int $days,
        public int $runs,
        public int $failures,
        public int $missed,
        public ?float $successRate,
        public ?float $averageRuntimeInSeconds,
        public ?float $p95RuntimeInSeconds,
        public ?int $averageMemoryInBytes,
        public ?int $maxMemoryInBytes,
        public ?string $lastFailedAt,
        public ?string $lastFailureMessage,
    ) {}
}
