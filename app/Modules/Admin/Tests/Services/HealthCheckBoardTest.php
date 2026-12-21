<?php

declare(strict_types=1);

use App\Modules\Admin\Data\HealthCheckResultData;
use App\Modules\Admin\Enums\HealthCheckArea;
use App\Modules\Admin\Enums\HealthCheckStatus;
use App\Modules\Admin\Services\HealthCheckBoard;
use Illuminate\Support\Facades\DB;
use Spatie\Health\ResultStores\StoredCheckResults\StoredCheckResult;
use Spatie\Health\ResultStores\StoredCheckResults\StoredCheckResults;

/**
 * A run with the given status of each check, in the given order.
 *
 * @param  array<string, string>  $statuses
 */
function healthRunWith(array $statuses): StoredCheckResults
{
    return new StoredCheckResults(now(), collect($statuses)
        ->map(static fn (string $status, string $checkName): StoredCheckResult => new StoredCheckResult(name: $checkName, label: $checkName, status: $status))
        ->values());
}

/**
 * @param  list<HealthCheckResultData>  $checks
 * @return list<string>
 */
function healthCheckNames(array $checks): array
{
    return array_column($checks, 'name');
}

it('puts the checks that need attention first, the most serious first, and does not repeat them in their area', function (): void {
    $board = resolve(HealthCheckBoard::class)->forRun(healthRunWith([
        'UsedDiskSpace' => 'warning',
        'Database' => 'ok',
        'Horizon' => 'failed',
        'Queue' => 'failed',
        'Cache' => 'ok',
        'Backups' => 'crashed',
    ]));

    expect(healthCheckNames($board['needsAttention']))->toBe(['Backups', 'Queue', 'Horizon', 'UsedDiskSpace'])
        ->and($board['areas'])->toHaveCount(2)
        ->and($board['areas'][0]['area'])->toBe(HealthCheckArea::Storage)
        ->and(healthCheckNames($board['areas'][0]['checks']))->toBe(['Database'])
        ->and($board['areas'][1]['area'])->toBe(HealthCheckArea::Processes)
        ->and(healthCheckNames($board['areas'][1]['checks']))->toBe(['Cache']);
});

it('keeps every check of the run, also one with an unknown name or status', function (): void {
    $board = resolve(HealthCheckBoard::class)->forRun(healthRunWith([
        'CustomCheck' => 'ok',
        'Environment' => 'skipped',
        'Redis' => 'exploded',
        'Schedule' => 'failed',
    ]));

    expect(healthCheckNames($board['needsAttention']))->toBe(['Schedule'])
        ->and(healthCheckNames($board['areas'][0]['checks']))->toBe(['Redis'])
        ->and($board['areas'][0]['checks'][0]->status)->toBe(HealthCheckStatus::NoData)
        ->and($board['areas'][1]['area'])->toBe(HealthCheckArea::Application)
        ->and(healthCheckNames($board['areas'][1]['checks']))->toBe(['Environment', 'CustomCheck']);
});

it('counts the checks in every status, the most serious first', function (): void {
    $board = resolve(HealthCheckBoard::class)->forRun(healthRunWith(['Database' => 'ok', 'Cache' => 'ok', 'Queue' => 'failed']));

    expect($board['statusCounts'])->toBe(['crashed' => 0, 'failed' => 1, 'warning' => 0, 'no_data' => 0, 'skipped' => 0, 'ok' => 2]);
});

it('takes the most serious status as the overall one', function (array $statuses, HealthCheckStatus $healthCheckStatus): void {
    /** @var array<string, string> $statuses */
    expect(resolve(HealthCheckBoard::class)->forRun(healthRunWith($statuses))['overallStatus'])->toBe($healthCheckStatus);
})->with([
    'all healthy' => [['Database' => 'ok', 'Cache' => 'ok'], HealthCheckStatus::Ok],
    'a failure over a warning' => [['Database' => 'warning', 'Cache' => 'failed', 'Redis' => 'ok'], HealthCheckStatus::Failed],
    'a skipped check does not count' => [['Database' => 'ok', 'Environment' => 'skipped'], HealthCheckStatus::Ok],
    'every check skipped' => [['Database' => 'skipped'], HealthCheckStatus::Skipped],
    'an unknown status is not healthy' => [['Database' => 'ok', 'Cache' => 'exploded'], HealthCheckStatus::NoData],
]);

it('writes the texts in the panel language and makes no query', function (): void {
    app()->setLocale('es');
    $storedCheckResults = new StoredCheckResults(now(), collect([
        new StoredCheckResult('UsedDiskSpace', 'Used Disk Space', 'The disk is almost full (93% used).', '93%', 'failed'),
        new StoredCheckResult('Database', 'Database', null, 'Ok', 'ok'),
    ]));
    $healthCheckBoard = resolve(HealthCheckBoard::class);
    DB::enableQueryLog();

    $board = $healthCheckBoard->forRun($storedCheckResults);

    expect(DB::getQueryLog())
        ->toBeEmpty()
        ->and($board['needsAttention'][0]->label)->toBe('Espacio en disco')
        ->and($board['needsAttention'][0]->message)->toBe('El disco está casi lleno: 93 % usado.')
        ->and($board['areas'][0]['checks'][0]->summary)->toBe('Correcto')
        ->and($board['areas'][0]['checks'][0]->message)
        ->toBeEmpty();
});

it('gives an empty board without a stored run', function (): void {
    $board = resolve(HealthCheckBoard::class)->forRun(null);

    expect($board['overallStatus'])->toBe(HealthCheckStatus::NoData)
        ->and(array_sum($board['statusCounts']))->toBe(0)
        ->and($board['needsAttention'])
        ->toBeEmpty()
        ->and($board['areas'])
        ->toBeEmpty();
});
