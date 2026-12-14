<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Spatie\Health\Models\HealthCheckResultHistoryItem;

/**
 * Run or roll back only the migration that indexes the health check history by check and time.
 */
function runHealthHistoryIndexMigration(string $command): void
{
    Artisan::call($command, [
        '--path' => __DIR__.'/../../Database/Migrations/2026_12_14_000000_add_check_name_index_to_health_check_result_history_items_table.php',
        '--realpath' => true,
    ]);
}

/**
 * The column lists of the health check history's indexes.
 *
 * @return list<list<string>>
 */
function healthHistoryIndexColumns(): array
{
    /** @var list<array{columns: list<string>}> $indexes */
    $indexes = Schema::getIndexes((new HealthCheckResultHistoryItem)->getTable());

    return array_map(static fn (array $index): array => $index['columns'], $indexes);
}

it('indexes the health check history by check name and then by time', function (): void {
    expect(healthHistoryIndexColumns())->toContain(['check_name', 'created_at']);
});

it('drops only its own index when rolled back', function (): void {
    try {
        runHealthHistoryIndexMigration('migrate:rollback');

        expect(healthHistoryIndexColumns())
            ->not->toContain(['check_name', 'created_at'])
            ->toContain(['created_at'])
            ->toContain(['batch']);
    } finally {
        Artisan::call('migrate:fresh');
    }
});
