<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Widgets;

use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Filament\Concerns\FillsDashboardRows;
use App\Modules\Admin\Filament\Pages\Health\HealthCheckResults;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\ScheduledTasks;
use App\Modules\Admin\Services\ScheduledTaskMonitor;
use App\Modules\User\Models\User;
use Carbon\CarbonImmutable;
use Filament\Widgets\Widget;
use Override;
use Spatie\Health\ResultStores\ResultStore;
use Spatie\Health\ResultStores\StoredCheckResults\StoredCheckResult;

/**
 * The state of the system on the dashboard: how many health checks were healthy, had a warning or failed in the
 * latest stored run of `health:check`, when that run finished, and how many scheduled tasks are late or failed,
 * with links to the Health and Scheduled tasks pages. Only administrators who may view the monitoring see it.
 */
class SystemHealthWidget extends Widget
{
    use FillsDashboardRows;

    public const string STATUS_OK = 'ok';

    public const string STATUS_WARNING = 'warning';

    public const string STATUS_FAILED = 'failed';

    /**
     * The stored check statuses counted as failed. `crashed` is a check that threw, so it fails like `failed`;
     * `skipped` checks are not counted.
     *
     * @var list<string>
     */
    private const array FAILING_STATUSES = ['failed', 'crashed'];

    #[Override]
    protected string $view = 'admin::filament.widgets.system-health';

    #[Override]
    public static function canView(): bool
    {
        $authenticatedUser = auth('admin')->user();

        return $authenticatedUser instanceof User
            && $authenticatedUser->can(AdminPermission::AdminMonitoringView->value);
    }

    /**
     * The counts of the latest stored health check run, or null when no run was stored yet.
     *
     * @return array{ok: int, warning: int, failed: int, overall: 'ok'|'warning'|'failed', checkedAt: CarbonImmutable}|null
     */
    public function getHealthChecks(): ?array
    {
        return self::latestHealthCheckCounts();
    }

    /**
     * The counts of the latest stored health check run by status, or null when no run was stored yet. The dashboard's
     * needs attention section reads the same counts.
     *
     * @return array{ok: int, warning: int, failed: int, overall: 'ok'|'warning'|'failed', checkedAt: CarbonImmutable}|null
     */
    public static function latestHealthCheckCounts(): ?array
    {
        $latestResults = resolve(ResultStore::class)->latestResults();

        if ($latestResults === null || $latestResults->storedCheckResults->isEmpty()) {
            return null;
        }

        $statuses = $latestResults->storedCheckResults
            ->map(static fn (StoredCheckResult $storedCheckResult): string => $storedCheckResult->status);

        $failedCount = $statuses->filter(static fn (string $status): bool => \in_array($status, self::FAILING_STATUSES, true))->count();
        $warningCount = $statuses->filter(static fn (string $status): bool => $status === self::STATUS_WARNING)->count();

        return [
            'ok' => $statuses->filter(static fn (string $status): bool => $status === self::STATUS_OK)->count(),
            'warning' => $warningCount,
            'failed' => $failedCount,
            'overall' => match (true) {
                $failedCount > 0 => self::STATUS_FAILED,
                $warningCount > 0 => self::STATUS_WARNING,
                default => self::STATUS_OK,
            },
            'checkedAt' => CarbonImmutable::instance($latestResults->finishedAt),
        ];
    }

    /**
     * How many monitored scheduled tasks are late or failed on their last run.
     */
    public function getScheduledTaskProblemCount(): int
    {
        return array_sum(resolve(ScheduledTaskMonitor::class)->problemTaskCounts());
    }

    public function getHealthUrl(): string
    {
        return HealthCheckResults::getUrl(panel: 'admin');
    }

    public function getScheduledTasksUrl(): string
    {
        return ScheduledTasks::getUrl(panel: 'admin');
    }
}
