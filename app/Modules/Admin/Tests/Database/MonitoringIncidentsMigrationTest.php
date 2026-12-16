<?php

declare(strict_types=1);

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Insert an incident of the Redis check with the given active key.
 */
function insertMonitoringIncident(?string $activeKey): int
{
    return DB::table('monitoring_incidents')->insertGetId([
        'target_type' => 'health_check',
        'target_key' => 'Redis',
        'kind' => 'failure',
        'severity' => 'critical',
        'status' => 'open',
        'active_key' => $activeKey,
        'opened_at' => now(),
    ]);
}

/**
 * The column lists of a table's indexes.
 *
 * @return list<list<string>>
 */
function monitoringIndexColumns(string $tableName): array
{
    /** @var list<array{columns: list<string>}> $indexes */
    $indexes = Schema::getIndexes($tableName);

    return array_map(static fn (array $index): array => $index['columns'], $indexes);
}

it('indexes the incidents by status, by target and by recovery', function (): void {
    expect(monitoringIndexColumns('monitoring_incidents'))
        ->toContain(['active_key'])
        ->toContain(['status', 'opened_at'])
        ->toContain(['target_type', 'target_key', 'opened_at'])
        ->toContain(['recovered_at']);
});

it('allows only one active incident per problem', function (): void {
    insertMonitoringIncident('health_check:Redis:failure');

    expect(fn (): int => insertMonitoringIncident('health_check:Redis:failure'))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('allows many recovered incidents of the same problem', function (): void {
    insertMonitoringIncident(null);
    insertMonitoringIncident(null);

    expect(DB::table('monitoring_incidents')->count())->toBe(2);
});

it('drops both tables when rolled back', function (): void {
    try {
        Artisan::call('migrate:rollback', [
            '--path' => __DIR__.'/../../Database/Migrations/2026_12_16_000100_create_monitoring_incidents_tables.php',
            '--realpath' => true,
        ]);

        expect(Schema::hasTable('monitoring_incidents'))->toBeFalse()
            ->and(Schema::hasTable('monitoring_incident_events'))->toBeFalse()
            ->and(Schema::hasTable('monitoring_targets'))->toBeTrue();
    } finally {
        Artisan::call('migrate:fresh');
    }
});
