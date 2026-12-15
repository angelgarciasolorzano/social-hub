<?php

declare(strict_types=1);

namespace App\Modules\Admin\Database\Factories;

use App\Modules\Admin\Jobs\RunDatabaseBackup;
use App\Modules\Admin\Models\FailedJob;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Override;

/**
 * @extends Factory<FailedJob>
 */
class FailedJobFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<FailedJob>
     */
    #[Override]
    protected $model = FailedJob::class;

    /**
     * Define the model's default state: a database backup that failed an hour ago on the default queue, with the
     * payload and the error Laravel stores.
     *
     * @return array<string, mixed>
     *
     * @phpstan-return array<model-property<FailedJob>, mixed>
     */
    public function definition(): array
    {
        $uuid = (string) Str::uuid();

        return [
            'uuid' => $uuid,
            'connection' => 'redis',
            'queue' => 'default',
            'payload' => $this->payloadFor(RunDatabaseBackup::class, 'default', $uuid),
            'exception' => "RuntimeException: The backup could not be written to the disk. in /var/www/app/Modules/Admin/Jobs/RunDatabaseBackup.php:42\nStack trace:\n#0 /var/www/vendor/laravel/framework/src/Illuminate/Container/BoundMethod.php(36): App\\Modules\\Admin\\Jobs\\RunDatabaseBackup->handle()\n#1 {main}",
            'failed_at' => CarbonImmutable::now()->subHour(),
        ];
    }

    /**
     * A failure of the given job class on the given queue.
     *
     * @param  class-string  $jobClass
     */
    public function forJob(string $jobClass, string $queue = 'default'): static
    {
        return $this->state(fn (array $attributes): array => [
            'queue' => $queue,
            'payload' => $this->payloadFor($jobClass, $queue, \is_string($attributes['uuid'] ?? null) ? $attributes['uuid'] : (string) Str::uuid()),
        ]);
    }

    /**
     * A payload shaped like the one Laravel queues, with the serialized job under `data.command`.
     *
     * @param  class-string  $jobClass
     */
    private function payloadFor(string $jobClass, string $queue, string $uuid): string
    {
        return json_encode([
            'uuid' => $uuid,
            'displayName' => $jobClass,
            'job' => 'Illuminate\\Queue\\CallQueuedHandler@call',
            'maxTries' => 3,
            'maxExceptions' => null,
            'failOnTimeout' => false,
            'backoff' => null,
            'timeout' => 120,
            'retryUntil' => null,
            'attempts' => 3,
            'pushedAt' => '1765702800.1234',
            'data' => [
                'commandName' => $jobClass,
                'command' => \sprintf('O:%d:"%s":1:{s:5:"queue";s:%d:"%s";}', \strlen($jobClass), $jobClass, \strlen($queue), $queue),
            ],
        ], JSON_THROW_ON_ERROR);
    }
}
