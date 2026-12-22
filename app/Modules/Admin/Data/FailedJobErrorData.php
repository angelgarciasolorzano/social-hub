<?php

declare(strict_types=1);

namespace App\Modules\Admin\Data;

use Spatie\LaravelData\Data;

/**
 * What a failed job's error says, read from `failed_jobs.exception`: the exception's class and message, the first
 * place in the application's own code (outside `vendor/`), relative to the project root, and why retrying it may
 * or may not help. Whatever the text does not say is null.
 */
final class FailedJobErrorData extends Data
{
    /**
     * The job used every attempt it had.
     */
    public const string OUTLOOK_EXHAUSTED = 'exhausted';

    /**
     * The job failed before using every attempt (`fail()`, `maxExceptions` or a timeout).
     */
    public const string OUTLOOK_FAILED_EARLY = 'failed_early';

    /**
     * The job's `retryUntil` has passed: a retry fails again at once.
     */
    public const string OUTLOOK_EXPIRED = 'expired';

    /**
     * @param  self::OUTLOOK_*|null  $retryOutlook
     */
    public function __construct(
        public ?string $exceptionClass,
        public string $message,
        public ?string $file,
        public ?int $line,
        public ?string $retryOutlook,
    ) {}
}
