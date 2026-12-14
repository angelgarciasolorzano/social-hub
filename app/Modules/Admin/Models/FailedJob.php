<?php

declare(strict_types=1);

namespace App\Modules\Admin\Models;

use App\Modules\Admin\Database\Factories\FailedJobFactory;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use JsonException;
use Override;

/**
 * A queued job that failed, as Laravel stores it in the failed jobs table (`queue.failed.table`). The application
 * only reads these rows: the queue worker writes them, and `queue:retry` and `queue:forget` remove them. The payload
 * holds the serialized job, so this model only exposes the job's name; `FailedJobPayloadReader` reads the rest of
 * the payload that is safe to show.
 *
 * @property int $id
 * @property string $uuid
 * @property string $connection
 * @property string $queue
 * @property string $payload
 * @property string $exception
 * @property CarbonImmutable $failed_at
 *
 * @mixin IdeHelperFailedJob
 */
#[UseFactory(FailedJobFactory::class)]
#[WithoutTimestamps]
class FailedJob extends Model
{
    /** @use HasFactory<FailedJobFactory> */
    use HasFactory;

    /**
     * The table Laravel stores the failed jobs in.
     */
    #[Override]
    public function getTable(): string
    {
        return config()->string('queue.failed.table');
    }

    /**
     * The job's name as the queue displays it (its class, or the command's class for a queued command), or null
     * when the payload does not say.
     */
    public function jobName(): ?string
    {
        $displayName = $this->decodedPayload()['displayName'] ?? null;

        return \is_string($displayName) && $displayName !== '' ? $displayName : null;
    }

    /**
     * The queue the job ran on.
     */
    public function queueName(): string
    {
        return $this->queue;
    }

    /**
     * The first line of the error the job failed with, without its stack trace.
     */
    public function exceptionMessage(): string
    {
        return trim(strtok($this->exception, "\n") ?: '');
    }

    /**
     * The payload decoded, or an empty array when it is not a JSON object.
     *
     * @return array<string, mixed>
     */
    public function decodedPayload(): array
    {
        try {
            $payload = json_decode($this->payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return [];
        }

        return \is_array($payload) ? $payload : [];
    }

    /**
     * Only the jobs that failed at or after the given moment.
     *
     * @param  Builder<static>  $builder
     */
    #[Scope]
    protected function failedSince(Builder $builder, CarbonInterface $since): void
    {
        $builder->where('failed_at', '>=', $since);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'failed_at' => 'immutable_datetime',
        ];
    }
}
