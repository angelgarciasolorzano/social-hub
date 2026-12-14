<?php

declare(strict_types=1);

use App\Modules\Admin\Checks\DatabaseBackupsCheck;
use App\Modules\Admin\Data\HealthCheckMeasurementData;
use App\Modules\Admin\Services\HealthCheckMeasurements;

/**
 * The measurements of a stored result, as `key => [value, unit, warningAt, failureAt, subject]`.
 *
 * @param  array<array-key, mixed>  $meta
 * @return array<string, array{float, string, ?float, ?float, ?string}>
 */
function measurementsOf(string $checkName, array $meta): array
{
    $measurements = [];

    foreach (resolve(HealthCheckMeasurements::class)->forResult($checkName, $meta) as $healthCheckMeasurementData) {
        $measurements[$healthCheckMeasurementData->key] = [$healthCheckMeasurementData->value, $healthCheckMeasurementData->unit, $healthCheckMeasurementData->warningAt, $healthCheckMeasurementData->failureAt, $healthCheckMeasurementData->subject];
    }

    return $measurements;
}

beforeEach(function (): void {
    config([
        'module.admin_monitoring.health.disk_warning_percentage' => 70,
        'module.admin_monitoring.health.disk_failure_percentage' => 90,
        'module.admin_monitoring.health.redis_memory_warning_mb' => 256,
        'module.admin_monitoring.health.redis_memory_failure_mb' => 512,
        'module.admin_monitoring.health.database_size_failure_gb' => 5,
        'module.admin_monitoring.health.backup_max_age_hours' => 26,
    ]);
});

it('compares the used disk space with the configured warning and failure limits', function (): void {
    expect(measurementsOf('UsedDiskSpace', ['disk_space_used_percentage' => 72]))
        ->toBe(['disk_space_used_percentage' => [72.0, HealthCheckMeasurementData::UNIT_PERCENT, 70.0, 90.0, null]]);

    config(['module.admin_monitoring.health.disk_failure_percentage' => 95]);

    expect(measurementsOf('UsedDiskSpace', ['disk_space_used_percentage' => 72])['disk_space_used_percentage'][3])->toBe(95.0);
});

it('reads the Redis memory and the database size with their limits', function (): void {
    expect(measurementsOf('RedisMemoryUsage', ['connection_name' => 'default', 'memory_usage' => 128.4]))
        ->toBe(['memory_usage' => [128.4, HealthCheckMeasurementData::UNIT_MEGABYTES, 256.0, 512.0, null]])
        ->and(measurementsOf('DatabaseSize', ['database_size' => 1.25]))
        ->toBe(['database_size' => [1.25, HealthCheckMeasurementData::UNIT_GIGABYTES, null, 5.0, null]]);
});

it('gives one measurement per table with the limit stored for it', function (): void {
    expect(measurementsOf('DatabaseTableSize', [
        'activity_log' => ['name' => 'activity_log', 'actualSize' => 120.5, 'maxSize' => 500],
        'health_check_result_history_items' => ['name' => 'health_check_result_history_items', 'actualSize' => 40, 'maxSize' => 100],
    ]))->toBe([
        'table:activity_log' => [120.5, HealthCheckMeasurementData::UNIT_MEGABYTES, null, 500.0, 'activity_log'],
        'table:health_check_result_history_items' => [40.0, HealthCheckMeasurementData::UNIT_MEGABYTES, null, 100.0, 'health_check_result_history_items'],
    ]);
});

it('compares the newest backup age with the maximum age and counts the backups without a limit', function (): void {
    expect(measurementsOf('Backups', [
        'minimum_size' => '0MB',
        'backup_count' => 7,
        DatabaseBackupsCheck::NEWEST_BACKUP_AGE_META_KEY => 5.3,
    ]))->toBe([
        DatabaseBackupsCheck::NEWEST_BACKUP_AGE_META_KEY => [5.3, HealthCheckMeasurementData::UNIT_HOURS, null, 26.0, null],
        'backup_count' => [7.0, HealthCheckMeasurementData::UNIT_COUNT, null, null, null],
    ]);
});

it('gives no measurement for a check that measures nothing or a meta without a number', function (string $checkName, array $meta): void {
    /** @var array<array-key, mixed> $meta */
    expect(resolve(HealthCheckMeasurements::class)->forResult($checkName, $meta))
        ->toBeEmpty();
})->with([
    'database connection' => ['Database', ['connection_name' => 'mysql']],
    'horizon' => ['Horizon', []],
    'disk without its number' => ['UsedDiskSpace', []],
    'disk with text' => ['UsedDiskSpace', ['disk_space_used_percentage' => 'full']],
    'table without a size' => ['DatabaseTableSize', ['activity_log' => ['name' => 'activity_log']]],
]);

it('gives the value as a share of its highest limit', function (): void {
    [$diskMeasurement] = resolve(HealthCheckMeasurements::class)->forResult('UsedDiskSpace', ['disk_space_used_percentage' => 45]);
    [, $backupCount] = resolve(HealthCheckMeasurements::class)->forResult('Backups', [DatabaseBackupsCheck::NEWEST_BACKUP_AGE_META_KEY => 2, 'backup_count' => 3]);

    expect($diskMeasurement->usedRatio())->toBe(0.5)
        ->and($backupCount->usedRatio())->toBeNull();
});
