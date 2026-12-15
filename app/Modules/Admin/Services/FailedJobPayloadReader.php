<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Data\FailedJobDetailsData;
use App\Modules\Admin\Models\FailedJob;
use Carbon\CarbonImmutable;

/**
 * The only reader of a failed job's payload. It takes from the payload the keys Laravel and Horizon write about how
 * the job was queued (its name, handler, attempts, limits and when it was pushed) and never reads `data`, which holds
 * the serialized job and its properties. A missing key, or one with an unexpected type, is null.
 */
final readonly class FailedJobPayloadReader
{
    /**
     * The details of the given failed job that are safe to show.
     */
    public function read(FailedJob $failedJob): FailedJobDetailsData
    {
        $payload = $failedJob->decodedPayload();

        return new FailedJobDetailsData(
            uuid: $failedJob->uuid,
            jobName: $failedJob->jobName(),
            handler: $this->stringOf($payload['job'] ?? null),
            queue: $failedJob->queueName(),
            connection: $failedJob->connection,
            attempts: $this->integerOf($payload['attempts'] ?? null),
            maxTries: $this->integerOf($payload['maxTries'] ?? null),
            maxExceptions: $this->integerOf($payload['maxExceptions'] ?? null),
            timeout: $this->integerOf($payload['timeout'] ?? null),
            backoff: $this->backoffOf($payload['backoff'] ?? null),
            retryUntil: $this->momentOf($payload['retryUntil'] ?? null),
            pushedAt: $this->momentOf($payload['pushedAt'] ?? $payload['createdAt'] ?? null),
            failedAt: $failedJob->failed_at,
        );
    }

    private function stringOf(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' ? $value : null;
    }

    private function integerOf(mixed $value): ?int
    {
        return \is_int($value) || (\is_string($value) && ctype_digit($value)) ? (int) $value : null;
    }

    /**
     * The seconds to wait between attempts, one value or a comma-separated list (`"10,30,60"`).
     */
    private function backoffOf(mixed $value): ?string
    {
        if (\is_int($value)) {
            return (string) $value;
        }

        return \is_string($value) && preg_match('/^\d+(,\d+)*$/', $value) === 1 ? $value : null;
    }

    /**
     * A Unix timestamp, whole (`createdAt`, `retryUntil`) or with microseconds (Horizon's `pushedAt`).
     */
    private function momentOf(mixed $value): ?CarbonImmutable
    {
        if (! is_numeric($value) || (float) $value <= 0) {
            return null;
        }

        return CarbonImmutable::createFromTimestamp((float) $value);
    }
}
