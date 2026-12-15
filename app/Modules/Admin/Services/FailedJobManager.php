<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\ActivityLog\Enums\Events\ActivityLogAdminEvent;
use App\Modules\ActivityLog\Services\ActivityLogger;
use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Models\FailedJob;
use App\Modules\User\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Artisan;

/**
 * The only writer of the failed jobs from the panel: it retries them with `queue:retry`, which pushes the job back
 * onto its queue and removes the failure, or discards them with `queue:forget`. Only an administrator who may run
 * the monitoring checks can do either. Each job is audited with its uuid, class and queue, never its payload. A
 * failure that no longer exists, because someone else already retried or discarded it, is skipped and not audited.
 */
final readonly class FailedJobManager
{
    public function __construct(
        private ActivityLogger $activityLogger,
    ) {}

    /**
     * Push the given failed jobs back onto their queues and return how many were retried.
     *
     * @param  list<string>  $uuids
     *
     * @throws AuthorizationException when the administrator may not run checks
     */
    public function retry(User $user, array $uuids): int
    {
        return $this->handle($user, $uuids, ActivityLogAdminEvent::FailedJobRetried, static function (FailedJob $failedJob): void {
            Artisan::call('queue:retry', ['id' => [$failedJob->uuid]]);
        });
    }

    /**
     * Discard the given failed jobs without running them again and return how many were discarded.
     *
     * @param  list<string>  $uuids
     *
     * @throws AuthorizationException when the administrator may not run checks
     */
    public function forget(User $user, array $uuids): int
    {
        return $this->handle($user, $uuids, ActivityLogAdminEvent::FailedJobForgotten, static function (FailedJob $failedJob): void {
            Artisan::call('queue:forget', ['id' => $failedJob->uuid]);
        });
    }

    /**
     * Apply the action to each failed job that still exists and audit it.
     *
     * @param  list<string>  $uuids
     * @param  callable(FailedJob): void  $action
     */
    private function handle(User $user, array $uuids, ActivityLogAdminEvent $activityLogAdminEvent, callable $action): int
    {
        throw_unless($user->can(AdminPermission::AdminMonitoringRunChecks->value), AuthorizationException::class);

        /** @var Collection<int, FailedJob> $failedJobs */
        $failedJobs = FailedJob::query()->whereIn('uuid', array_values(array_unique($uuids)))->get();

        foreach ($failedJobs as $failedJob) {
            $action($failedJob);

            $this->activityLogger->record(
                $activityLogAdminEvent,
                causer: $user,
                properties: [
                    'uuid' => $failedJob->uuid,
                    'job' => $failedJob->jobName(),
                    'queue' => $failedJob->queueName(),
                ],
            );
        }

        return $failedJobs->count();
    }
}
