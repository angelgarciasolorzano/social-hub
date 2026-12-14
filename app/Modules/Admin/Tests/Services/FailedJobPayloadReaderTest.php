<?php

declare(strict_types=1);

use App\Modules\Admin\Database\Factories\FailedJobFactory;
use App\Modules\Admin\Jobs\RunDatabaseBackup;
use App\Modules\Admin\Models\FailedJob;
use App\Modules\Admin\Services\FailedJobPayloadReader;

/**
 * Store a failed job with the given payload.
 *
 * @param  array<string, mixed>|string  $payload
 */
function failedJobWithPayload(array|string $payload): FailedJob
{
    /** @var FailedJobFactory $failedJobFactory */
    $failedJobFactory = FailedJob::factory();

    return $failedJobFactory->createOne([
        'connection' => 'redis',
        'queue' => 'backups',
        'payload' => \is_string($payload) ? $payload : json_encode($payload, JSON_THROW_ON_ERROR),
    ]);
}

it('reads where the job ran, its attempts and its limits', function (): void {
    $failedJob = failedJobWithPayload([
        'displayName' => RunDatabaseBackup::class,
        'job' => 'Illuminate\\Queue\\CallQueuedHandler@call',
        'maxTries' => 3,
        'maxExceptions' => 2,
        'timeout' => 120,
        'backoff' => '10,30,60',
        'retryUntil' => 1765706400,
        'attempts' => 3,
        'pushedAt' => '1765702800.1234',
        'data' => ['commandName' => RunDatabaseBackup::class, 'command' => 'O:8:"stdClass":0:{}'],
    ]);

    $failedJobDetailsData = resolve(FailedJobPayloadReader::class)->read($failedJob);

    expect($failedJobDetailsData->uuid)->toBe($failedJob->uuid)
        ->and($failedJobDetailsData->jobName)->toBe(RunDatabaseBackup::class)
        ->and($failedJobDetailsData->handler)->toBe('Illuminate\\Queue\\CallQueuedHandler@call')
        ->and($failedJobDetailsData->queue)->toBe('backups')
        ->and($failedJobDetailsData->connection)->toBe('redis')
        ->and($failedJobDetailsData->attempts)->toBe(3)
        ->and($failedJobDetailsData->maxTries)->toBe(3)
        ->and($failedJobDetailsData->maxExceptions)->toBe(2)
        ->and($failedJobDetailsData->timeout)->toBe(120)
        ->and($failedJobDetailsData->backoff)->toBe('10,30,60')
        ->and($failedJobDetailsData->retryUntil?->getTimestamp())->toBe(1765706400)
        ->and($failedJobDetailsData->pushedAt?->getTimestamp())->toBe(1765702800)
        ->and($failedJobDetailsData->failedAt->equalTo($failedJob->failed_at))->toBeTrue();
});

it('never takes anything from the serialized job', function (): void {
    $serializedJob = serialize(['email' => 'person@example.com', 'token' => 'secret-reset-token-123']);
    $failedJob = failedJobWithPayload([
        'displayName' => RunDatabaseBackup::class,
        'maxTries' => 1,
        'data' => ['commandName' => RunDatabaseBackup::class, 'command' => $serializedJob],
    ]);

    $failedJobDetails = json_encode(resolve(FailedJobPayloadReader::class)->read($failedJob)->toArray(), JSON_THROW_ON_ERROR);

    expect($failedJobDetails)->not->toContain('person@example.com')
        ->and($failedJobDetails)->not->toContain('secret-reset-token-123')
        ->and($failedJobDetails)->not->toContain('O:');
});

it('leaves out what the payload does not say', function (string $payload): void {
    $failedJobDetailsData = resolve(FailedJobPayloadReader::class)->read(failedJobWithPayload($payload));

    expect($failedJobDetailsData->jobName)->toBeNull()
        ->and($failedJobDetailsData->handler)->toBeNull()
        ->and($failedJobDetailsData->attempts)->toBeNull()
        ->and($failedJobDetailsData->maxTries)->toBeNull()
        ->and($failedJobDetailsData->timeout)->toBeNull()
        ->and($failedJobDetailsData->backoff)->toBeNull()
        ->and($failedJobDetailsData->retryUntil)->toBeNull()
        ->and($failedJobDetailsData->pushedAt)->toBeNull()
        ->and($failedJobDetailsData->queue)->toBe('backups');
})->with([
    'not JSON' => ['{not json'],
    'an empty object' => ['{}'],
    'values of the wrong type' => ['{"displayName":["x"],"job":5,"maxTries":"many","timeout":-1.5,"backoff":"soon","retryUntil":"later","pushedAt":0}'],
]);
