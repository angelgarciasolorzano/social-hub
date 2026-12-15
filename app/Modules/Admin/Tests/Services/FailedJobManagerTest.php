<?php

declare(strict_types=1);

use App\Modules\ActivityLog\Enums\Events\ActivityLogAdminEvent;
use App\Modules\Admin\Database\Factories\FailedJobFactory;
use App\Modules\Admin\Database\Seeders\AdminAuthorizationSeeder;
use App\Modules\Admin\Enums\AdminRole;
use App\Modules\Admin\Jobs\RunBackupCleanup;
use App\Modules\Admin\Jobs\RunDatabaseBackup;
use App\Modules\Admin\Models\FailedJob;
use App\Modules\Admin\Services\FailedJobManager;
use App\Modules\Admin\Tests\Support\FakeQueue;
use App\Modules\User\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Queue;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    $this->seed(AdminAuthorizationSeeder::class);
    Queue::fake();
});

function failedJobAdministrator(AdminRole $adminRole): User
{
    $user = createUser();
    $user->assignRole($adminRole->value);

    return $user;
}

/**
 * Store a failure of the given job on the given queue.
 *
 * @param  class-string  $jobClass
 */
function storedFailedJob(string $jobClass, string $queue): FailedJob
{
    /** @var FailedJobFactory $failedJobFactory */
    $failedJobFactory = FailedJob::factory();

    return $failedJobFactory->forJob($jobClass, $queue)->createOne();
}

/**
 * Retry or discard the given failed jobs as the given administrator.
 *
 * @param  list<string>  $uuids
 */
function handleFailedJobs(string $action, User $user, array $uuids): int
{
    $failedJobManager = resolve(FailedJobManager::class);

    return match ($action) {
        'retry' => $failedJobManager->retry($user, $uuids),
        'forget' => $failedJobManager->forget($user, $uuids),
        default => throw new LogicException("Unknown action [{$action}]."),
    };
}

it('pushes the retried jobs back onto their queues and audits each one', function (): void {
    $user = failedJobAdministrator(AdminRole::AdminMonitoringOperator);
    $failedJob = storedFailedJob(RunDatabaseBackup::class, 'backups');
    $cleanupFailure = storedFailedJob(RunBackupCleanup::class, 'default');
    $untouchedFailure = storedFailedJob(RunDatabaseBackup::class, 'default');

    $retriedCount = resolve(FailedJobManager::class)->retry($user, [$failedJob->uuid, $cleanupFailure->uuid]);

    expect($retriedCount)->toBe(2)
        ->and(FailedJob::query()->pluck('uuid')->all())->toBe([$untouchedFailure->uuid])
        ->and(FakeQueue::rawPushedQueues())->toEqualCanonicalizing(['backups', 'default'])
        ->and(Activity::query()->where('event', ActivityLogAdminEvent::FailedJobRetried->value)->where('causer_id', $user->id)->get()
            ->map(fn (Activity $activity): array => $activity->properties?->all() ?? [])->sortBy('queue')->values()->all())
        ->toEqual([
            ['uuid' => $failedJob->uuid, 'job' => RunDatabaseBackup::class, 'queue' => 'backups'],
            ['uuid' => $cleanupFailure->uuid, 'job' => RunBackupCleanup::class, 'queue' => 'default'],
        ]);
});

it('discards a failed job without running it again', function (): void {
    $user = failedJobAdministrator(AdminRole::AdminMonitoringOperator);
    $failedJob = storedFailedJob(RunDatabaseBackup::class, 'backups');

    $forgottenCount = resolve(FailedJobManager::class)->forget($user, [$failedJob->uuid]);

    $activity = Activity::query()->sole();

    expect($forgottenCount)->toBe(1)
        ->and(FailedJob::query()->count())->toBe(0)
        ->and(FakeQueue::rawPushedQueues())->toBeEmpty()
        ->and($activity)
        ->event->toBe(ActivityLogAdminEvent::FailedJobForgotten->value)
        ->log_name->toBe('admin')
        ->causer_id->toBe($user->id)
        ->and($activity->properties?->all())->toEqual(['uuid' => $failedJob->uuid, 'job' => RunDatabaseBackup::class, 'queue' => 'backups']);
});

it('refuses a monitoring reader and changes nothing', function (string $action): void {
    $user = failedJobAdministrator(AdminRole::AdminMonitoringReader);
    $failedJob = storedFailedJob(RunDatabaseBackup::class, 'backups');

    expect(fn (): int => handleFailedJobs($action, $user, [$failedJob->uuid]))->toThrow(AuthorizationException::class)
        ->and(FailedJob::query()->count())->toBe(1)
        ->and(FakeQueue::rawPushedQueues())->toBeEmpty()
        ->and(Activity::query()->count())->toBe(0);
})->with(['retry', 'forget']);

it('skips a failed job that no longer exists without auditing it', function (string $action): void {
    $user = failedJobAdministrator(AdminRole::AdminMonitoringOperator);
    $failedJob = storedFailedJob(RunDatabaseBackup::class, 'backups');

    $handledCount = handleFailedJobs($action, $user, [$failedJob->uuid, 'b0a1c6b2-6f53-4a8e-9a43-1d2c3b4a5f60', $failedJob->uuid]);

    expect($handledCount)->toBe(1)
        ->and(Activity::query()->count())->toBe(1);
})->with(['retry', 'forget']);
