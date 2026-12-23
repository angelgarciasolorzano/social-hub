<?php

declare(strict_types=1);

use App\Modules\Admin\Database\Factories\FailedJobFactory;
use App\Modules\Admin\Jobs\RunBackupCleanup;
use App\Modules\Admin\Jobs\RunDatabaseBackup;
use App\Modules\Admin\Models\FailedJob;
use Carbon\CarbonImmutable;

it('reads the job name, the queue and the first line of the error without where it was thrown', function (): void {
    /** @var FailedJobFactory $failedJobFactory */
    $failedJobFactory = FailedJob::factory();
    $failedJob = $failedJobFactory->forJob(RunDatabaseBackup::class, 'backups')->createOne();

    expect($failedJob->jobName())->toBe(RunDatabaseBackup::class)
        ->and($failedJob->queueName())->toBe('backups')
        ->and($failedJob->exceptionMessage())->toBe('RuntimeException: The backup could not be written to the disk.')
        ->and($failedJob->exceptionMessage())->not->toContain('Stack trace');
});

it('keeps the first line as it is when it does not end with where the error was thrown', function (): void {
    /** @var FailedJobFactory $failedJobFactory */
    $failedJobFactory = FailedJob::factory();
    $failedJob = $failedJobFactory->createOne();
    $failedJob->forceFill(['exception' => "Job timed out in 120 seconds\nmore"])->save();

    expect($failedJob->exceptionMessage())->toBe('Job timed out in 120 seconds');
});

it('only keeps the jobs that failed since the given moment', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 12:00:00'));

    /** @var FailedJobFactory $failedJobFactory */
    $failedJobFactory = FailedJob::factory();
    $recentFailedJob = $failedJobFactory->forJob(RunDatabaseBackup::class)->createOne(['failed_at' => CarbonImmutable::now()->subHours(3)]);
    $failedJobFactory->forJob(RunBackupCleanup::class)->createOne(['failed_at' => CarbonImmutable::now()->subDays(2)]);

    $failedJobUuids = FailedJob::query()->failedSince(CarbonImmutable::now()->subDay())->pluck('uuid')->all();

    expect($failedJobUuids)->toBe([$recentFailedJob->uuid])
        ->and($recentFailedJob->failed_at->toDateTimeString())->toBe('2026-12-10 09:00:00');
});

it('has no job name when the payload does not say', function (string $payload): void {
    /** @var FailedJobFactory $failedJobFactory */
    $failedJobFactory = FailedJob::factory();
    $failedJob = $failedJobFactory->createOne(['payload' => $payload]);

    expect($failedJob->jobName())->toBeNull();
})->with([
    'not JSON' => ['{not json'],
    'not an object' => ['"a string"'],
    'without a display name' => ['{"job":"Illuminate\\\\Queue\\\\CallQueuedHandler@call"}'],
    'with an empty display name' => ['{"displayName":""}'],
]);
