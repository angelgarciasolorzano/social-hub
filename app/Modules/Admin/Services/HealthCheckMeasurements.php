<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Checks\DatabaseBackupsCheck;
use App\Modules\Admin\Data\HealthCheckMeasurementData;
use App\Modules\Admin\Providers\AdminServiceProvider;
use Illuminate\Support\Facades\Config;

/**
 * The numbers each health check stores in its `meta` and the limits they are compared against, read from a stored
 * result without running the check again. The limits are the ones `AdminServiceProvider::registerHealthChecks()`
 * gives the checks, from `module.admin_monitoring.health`; a table's limit is the one its check stored with it.
 * A check that measures nothing, or a `meta` without the expected number, gives no measurement.
 */
final readonly class HealthCheckMeasurements
{
    /**
     * The prefix of a table size measurement's key, followed by the table's name.
     */
    public const string TABLE_SIZE_KEY_PREFIX = 'table:';

    private const string LABEL_PREFIX = 'admin/monitoring.health.detail.measurements.';

    /**
     * The measurements of a stored result of the given check.
     *
     * @param  array<array-key, mixed>  $meta
     * @return list<HealthCheckMeasurementData>
     */
    public function forResult(string $checkName, array $meta): array
    {
        $measurements = match ($checkName) {
            'UsedDiskSpace' => [$this->measurement(
                'disk_space_used_percentage',
                $meta,
                HealthCheckMeasurementData::UNIT_PERCENT,
                $this->threshold('disk_warning_percentage'),
                $this->threshold('disk_failure_percentage'),
            )],
            'RedisMemoryUsage' => [$this->measurement(
                'memory_usage',
                $meta,
                HealthCheckMeasurementData::UNIT_MEGABYTES,
                $this->threshold('redis_memory_warning_mb'),
                $this->threshold('redis_memory_failure_mb'),
            )],
            'DatabaseSize' => [$this->measurement(
                'database_size',
                $meta,
                HealthCheckMeasurementData::UNIT_GIGABYTES,
                null,
                $this->threshold('database_size_failure_gb'),
            )],
            'DatabaseTableSize' => $this->tableSizes($meta),
            'Backups' => [
                $this->measurement(
                    DatabaseBackupsCheck::NEWEST_BACKUP_AGE_META_KEY,
                    $meta,
                    HealthCheckMeasurementData::UNIT_HOURS,
                    null,
                    $this->threshold('backup_max_age_hours'),
                ),
                $this->measurement('backup_count', $meta, HealthCheckMeasurementData::UNIT_COUNT, null, null),
            ],
            default => [],
        };

        return array_values(array_filter($measurements));
    }

    /**
     * @param  array<array-key, mixed>  $meta
     * @param  HealthCheckMeasurementData::UNIT_*  $unit
     */
    private function measurement(string $metaKey, array $meta, string $unit, ?float $warningAt, ?float $failureAt): ?HealthCheckMeasurementData
    {
        $value = $meta[$metaKey] ?? null;

        if (! is_numeric($value)) {
            return null;
        }

        return new HealthCheckMeasurementData(
            key: $metaKey,
            label: self::LABEL_PREFIX.$metaKey,
            subject: null,
            value: (float) $value,
            unit: $unit,
            warningAt: $warningAt,
            failureAt: $failureAt,
        );
    }

    /**
     * One measurement per table the table size check measured, each with the limit it stored for that table.
     *
     * @param  array<array-key, mixed>  $meta
     * @return list<HealthCheckMeasurementData>
     */
    private function tableSizes(array $meta): array
    {
        $measurements = [];

        foreach ($meta as $metum) {
            if (! \is_array($metum) || ! \is_string($metum['name'] ?? null) || ! is_numeric($metum['actualSize'] ?? null)) {
                continue;
            }

            $maximumSize = $metum['maxSize'] ?? null;

            $measurements[] = new HealthCheckMeasurementData(
                key: self::TABLE_SIZE_KEY_PREFIX.$metum['name'],
                label: self::LABEL_PREFIX.'table_size',
                subject: $metum['name'],
                value: (float) $metum['actualSize'],
                unit: HealthCheckMeasurementData::UNIT_MEGABYTES,
                warningAt: null,
                failureAt: is_numeric($maximumSize) ? (float) $maximumSize : null,
            );
        }

        return $measurements;
    }

    private function threshold(string $name): ?float
    {
        $threshold = Config::get(AdminServiceProvider::HEALTH_THRESHOLDS.'.'.$name);

        return is_numeric($threshold) ? (float) $threshold : null;
    }
}
