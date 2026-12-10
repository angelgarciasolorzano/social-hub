<?php

declare(strict_types=1);

use Illuminate\Support\Str;
use Spatie\Health\Models\HealthCheckResultHistoryItem;

/**
 * Store one run of the health checks, as `health:check` does, with the given status for each check.
 *
 * @param  array<string, string>  $statusesByCheckName
 */
function storeHealthCheckRun(array $statusesByCheckName): void
{
    $batch = (string) Str::uuid();

    foreach ($statusesByCheckName as $checkName => $status) {
        HealthCheckResultHistoryItem::query()->create([
            'check_name' => $checkName,
            'check_label' => $checkName,
            'status' => $status,
            'notification_message' => '',
            'short_summary' => $status,
            'meta' => [],
            'ended_at' => now(),
            'batch' => $batch,
        ]);
    }
}

it('answers 200 when every check of the last run is healthy', function (): void {
    storeHealthCheckRun(['Database' => 'ok', 'Cache' => 'ok']);

    $this->get('/up')->assertOk();
});

it('answers 500 when a check of the last run failed', function (string $failingStatus): void {
    storeHealthCheckRun(['Database' => 'ok', 'Cache' => $failingStatus]);

    $this->get('/up')->assertInternalServerError();
})->with(['failed', 'crashed']);

it('answers 200 when a check of the last run only warns', function (): void {
    storeHealthCheckRun(['Database' => 'ok', 'UsedDiskSpace' => 'warning']);

    $this->get('/up')->assertOk();
});

it('answers 200 when the checks have never run', function (): void {
    $this->get('/up')->assertOk();
});

it('only reads the last run of the checks', function (): void {
    storeHealthCheckRun(['Cache' => 'failed']);
    $this->travel(1)->minutes();
    storeHealthCheckRun(['Cache' => 'ok']);

    $this->get('/up')->assertOk();
});
