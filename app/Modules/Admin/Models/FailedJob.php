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
     * Where PHP says an exception was thrown, at the end of its first line: ` in /var/www/app/Jobs/Job.php:42`.
     */
    private const string THROWN_AT_PATTERN = '/\s+in\s+\S+:\d+$/';

    /**
     * The job's class from the payload's `displayName`, in SQL, or null when the payload is not valid JSON: reading a
     * path from text that is not JSON fails the whole query in MySQL, so the filters and the search check it first.
     */
    private const string JOB_NAME_SQL = "CASE WHEN JSON_VALID(payload) THEN JSON_UNQUOTE(JSON_EXTRACT(payload, '$.displayName')) END";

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
     * The first line of the error the job failed with, without its stack trace nor where PHP threw it
     * (` in /path/file.php:42`), so the panel's lists never show a server path.
     */
    public function exceptionMessage(): string
    {
        $firstLine = strtok($this->exception, "\n");

        return $firstLine === false ? '' : trim((string) preg_replace(self::THROWN_AT_PATTERN, '', $firstLine));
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

        if (! \is_array($payload)) {
            return [];
        }

        $decodedPayload = [];

        foreach ($payload as $key => $value) {
            if (\is_string($key)) {
                $decodedPayload[$key] = $value;
            }
        }

        return $decodedPayload;
    }

    /**
     * The classes of the jobs that failed, as their payloads name them, sorted. A payload that is not valid JSON is
     * left out.
     *
     * @return list<string>
     */
    public static function failedJobNames(): array
    {
        $jobNames = [];

        foreach (self::query()->selectRaw(self::JOB_NAME_SQL.' as job_name')->distinct()->toBase()->pluck('job_name') as $jobName) {
            if (\is_string($jobName) && $jobName !== '') {
                $jobNames[] = $jobName;
            }
        }

        sort($jobNames);

        return $jobNames;
    }

    /**
     * Only the jobs whose payload names the given class.
     *
     * @param  Builder<static>  $builder
     */
    #[Scope]
    protected function namedJob(Builder $builder, string $jobName): void
    {
        $builder->whereRaw(self::JOB_NAME_SQL.' = ?', [$jobName]);
    }

    /**
     * Only the jobs whose payload names a class that contains the given text.
     *
     * @param  Builder<static>  $builder
     */
    #[Scope]
    protected function jobNameContains(Builder $builder, string $search): void
    {
        $builder->whereRaw(self::JOB_NAME_SQL.' like ?', ['%'.addcslashes($search, '%_\\').'%']);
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
