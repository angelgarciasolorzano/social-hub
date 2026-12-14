<?php

declare(strict_types=1);

namespace App\Modules\Admin\Data;

use Spatie\LaravelData\Data;

/**
 * One number a health check stored with its result, with the limits it is compared against. `label` is a
 * translation key and `subject` what it measures when the check measures several things (a table's name); the
 * warning and failure limits are null when the check has none.
 */
final class HealthCheckMeasurementData extends Data
{
    public const string UNIT_PERCENT = 'percent';

    public const string UNIT_MEGABYTES = 'mb';

    public const string UNIT_GIGABYTES = 'gb';

    public const string UNIT_HOURS = 'hours';

    public const string UNIT_COUNT = 'count';

    /**
     * @param  self::UNIT_*  $unit
     */
    public function __construct(
        public string $key,
        public string $label,
        public ?string $subject,
        public float $value,
        public string $unit,
        public ?float $warningAt,
        public ?float $failureAt,
    ) {}

    /**
     * The value as a share of its highest limit (1.0 at the limit), or null when it has no limit.
     */
    public function usedRatio(): ?float
    {
        $limit = $this->failureAt ?? $this->warningAt;

        return $limit === null || $limit <= 0.0 ? null : $this->value / $limit;
    }
}
