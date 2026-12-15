<?php

declare(strict_types=1);

namespace App\Modules\Admin\Data;

use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/**
 * What the panel may show about a failed job: where it ran, how often it was tried and the limits it ran with. It
 * never holds the serialized job (`data.command`), whose properties can carry personal data or secrets. Every field
 * the payload may lack is null.
 */
final class FailedJobDetailsData extends Data
{
    public function __construct(
        public string $uuid,
        public ?string $jobName,
        public ?string $handler,
        public string $queue,
        public string $connection,
        public ?int $attempts,
        public ?int $maxTries,
        public ?int $maxExceptions,
        public ?int $timeout,
        public ?string $backoff,
        public ?CarbonImmutable $retryUntil,
        public ?CarbonImmutable $pushedAt,
        public CarbonImmutable $failedAt,
    ) {}
}
