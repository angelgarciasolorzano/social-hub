<?php

declare(strict_types=1);

use App\Modules\Admin\Data\FailedJobDetailsData;
use App\Modules\Admin\Data\FailedJobErrorData;
use App\Modules\Admin\Database\Factories\FailedJobFactory;
use App\Modules\Admin\Models\FailedJob;
use App\Modules\Admin\Services\FailedJobErrorReader;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;

/**
 * Read the error of a failed job stored with the given exception text, with the given attempts and limits.
 */
function failedJobError(string $exception, ?int $attempts = 3, ?int $maxTries = 3, ?CarbonImmutable $retryUntil = null): FailedJobErrorData
{
    /** @var FailedJobFactory $failedJobFactory */
    $failedJobFactory = FailedJob::factory();
    $failedJob = $failedJobFactory->createOne(['exception' => $exception]);

    $failedJobDetailsData = new FailedJobDetailsData(
        uuid: $failedJob->uuid,
        jobName: null,
        handler: null,
        queue: $failedJob->queue,
        connection: $failedJob->connection,
        attempts: $attempts,
        maxTries: $maxTries,
        maxExceptions: null,
        timeout: null,
        backoff: null,
        retryUntil: $retryUntil,
        pushedAt: null,
        failedAt: $failedJob->failed_at,
    );

    return resolve(FailedJobErrorReader::class)->read($failedJob, $failedJobDetailsData);
}

it('reads the class, the message and the first place in the application, relative to the project root', function (): void {
    $root = base_path();
    $exception = "Illuminate\\Http\\Client\\ConnectionException: cURL error 28: Operation timed out in {$root}/vendor/laravel/framework/src/Illuminate/Http/Client/PendingRequest.php:1645\n"
        ."Stack trace:\n"
        ."#0 {$root}/vendor/laravel/framework/src/Illuminate/Support/helpers.php(338): Illuminate\\Http\\Client\\PendingRequest->send()\n"
        ."#1 [internal function]: Illuminate\\Http\\Client\\PendingRequest->post()\n"
        ."#2 {$root}/app/Modules/Admin/Jobs/RunDatabaseBackup.php(42): Illuminate\\Http\\Client\\PendingRequest->post()\n"
        ."#3 {$root}/app/Modules/Admin/Jobs/RunBackupCleanup.php(18): App\\Modules\\Admin\\Jobs\\RunDatabaseBackup->handle()\n"
        .'#4 {main}';

    expect(failedJobError($exception))
        ->exceptionClass->toBe(ConnectionException::class)
        ->message->toBe('cURL error 28: Operation timed out')
        ->file->toBe('app/Modules/Admin/Jobs/RunDatabaseBackup.php')
        ->line->toBe(42)
        ->retryOutlook->toBe(FailedJobErrorData::OUTLOOK_EXHAUSTED);
});

it('keeps only the application path of a trace written on another server', function (): void {
    $exception = "RuntimeException: The backup could not be written to the disk. in /var/www/social-hub/app/Modules/Admin/Jobs/RunDatabaseBackup.php:42\n"
        ."Stack trace:\n#0 /var/www/social-hub/vendor/laravel/framework/src/Illuminate/Container/BoundMethod.php(36): handle()\n#1 {main}";

    $failedJobErrorData = failedJobError($exception);

    expect($failedJobErrorData->file)->toBe('app/Modules/Admin/Jobs/RunDatabaseBackup.php')
        ->and($failedJobErrorData->line)->toBe(42)
        ->and(json_encode($failedJobErrorData->toArray(), JSON_THROW_ON_ERROR))->not->toContain('/var/www');
});

it('cuts a server root called app at the folder of this project', function (): void {
    $exception = "RuntimeException: Broken in /app/vendor/acme/package/src/Thing.php:10\nStack trace:\n#0 /app/app/Modules/Admin/Jobs/RunDatabaseBackup.php(42): run()\n#1 {main}";

    expect(failedJobError($exception))
        ->file->toBe('app/Modules/Admin/Jobs/RunDatabaseBackup.php')
        ->line->toBe(42);
});

it('reads the cause of a chained exception and a message that holds " in " and several lines', function (): void {
    $exception = "RuntimeException: Disk full in step two\nwhile writing in /srv/app/app/Modules/Admin/Services/BackupManagementService.php:80\n"
        ."Stack trace:\n#0 {main}\n\n"
        ."Next Illuminate\\Queue\\MaxAttemptsExceededException: Too many attempts in /srv/app/vendor/laravel/framework/src/Illuminate/Queue/Worker.php:800\n"
        ."Stack trace:\n#0 {main}";

    expect(failedJobError($exception))
        ->exceptionClass->toBe('RuntimeException')
        ->message->toBe("Disk full in step two\nwhile writing")
        ->file->toBe('app/Modules/Admin/Services/BackupManagementService.php')
        ->line->toBe(80);
});

it('gives no class nor place for a trace without application code or a text it cannot parse', function (string $exception, ?string $exceptionClass, string $message): void {
    expect(failedJobError($exception))
        ->exceptionClass->toBe($exceptionClass)
        ->message->toBe($message)
        ->file->toBeNull()
        ->line->toBeNull();
})->with([
    'only vendor frames' => [
        "LogicException: Broken in /srv/app/vendor/acme/package/src/Thing.php:10\nStack trace:\n#0 /srv/app/vendor/acme/package/src/Other.php(5): run()\n#1 {main}",
        'LogicException',
        'Broken',
    ],
    'free text' => ['The worker was killed.', null, 'The worker was killed.'],
    'empty' => ['', null, ''],
]);

it('says whether a retry can help from the attempts and the time to retry', function (?int $attempts, ?int $maxTries, ?CarbonImmutable $retryUntil, ?string $retryOutlook): void {
    expect(failedJobError('The worker was killed.', $attempts, $maxTries, $retryUntil)->retryOutlook)->toBe($retryOutlook);
})->with([
    'every attempt used' => [3, 3, null, FailedJobErrorData::OUTLOOK_EXHAUSTED],
    'failed before its last attempt' => [1, 3, null, FailedJobErrorData::OUTLOOK_FAILED_EARLY],
    'time to retry has passed' => [1, 3, CarbonImmutable::now()->subHour(), FailedJobErrorData::OUTLOOK_EXPIRED],
    'time to retry still open' => [3, 3, CarbonImmutable::now()->addHour(), FailedJobErrorData::OUTLOOK_EXHAUSTED],
    'payload does not tell' => [null, null, null, null],
]);
