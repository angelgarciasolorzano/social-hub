<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\ActivityLog\Enums\Events\ActivityLogAdminEvent;
use App\Modules\ActivityLog\Services\ActivityLogger;
use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\User\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Artisan;
use Spatie\Health\Commands\RunHealthChecksCommand;

/**
 * Runs every health check from the panel, outside the scheduler, as `health:check` does: the results are stored in
 * the history like any other run. Only an administrator who may run the monitoring checks can do it, and each run is
 * audited with who asked for it and from where: the Health page, or the detail of a check (`check`). A run whose
 * command throws is not audited, and the exception goes on to the caller.
 */
final readonly class HealthChecksRunner
{
    public const string SOURCE_BOARD = 'board';

    public const string SOURCE_DETAIL = 'detail';

    public function __construct(private ActivityLogger $activityLogger) {}

    /**
     * Run the checks for the administrator, from the Health page without a check name, or from the detail of the
     * named check.
     *
     * @throws AuthorizationException when the administrator may not run checks
     */
    public function run(User $user, ?string $checkName = null): void
    {
        throw_unless($user->can(AdminPermission::AdminMonitoringRunChecks->value), AuthorizationException::class);

        Artisan::call(RunHealthChecksCommand::class);

        $this->activityLogger->record(
            ActivityLogAdminEvent::HealthChecksRun,
            causer: $user,
            properties: [
                'source' => $checkName === null ? self::SOURCE_BOARD : self::SOURCE_DETAIL,
                'check' => $checkName,
            ],
        );
    }
}
