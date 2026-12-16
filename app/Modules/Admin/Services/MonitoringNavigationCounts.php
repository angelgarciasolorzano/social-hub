<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Enums\MonitoringSeverity;
use App\Modules\Admin\Filament\Widgets\SystemHealthWidget;
use App\Modules\Admin\Models\FailedJob;
use App\Modules\Admin\Models\MonitoringIncident;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\Scoped;

/**
 * Counts what needs attention in each monitoring section, for the panel's navigation. Every count is null when there
 * is nothing to show and is read once per request, because Filament asks for it several times (the number, its color
 * and its tooltip). Everything comes from the database, so the navigation never depends on Horizon's Redis.
 */
#[Scoped]
final readonly class MonitoringNavigationCounts
{
    public function __construct(private ScheduledTaskMonitor $scheduledTaskMonitor) {}

    /**
     * How many health checks failed in the latest stored run; a warning does not count.
     */
    public function failingHealthChecks(): ?int
    {
        return once(fn (): ?int => $this->positiveOrNull(SystemHealthWidget::latestHealthCheckCounts()['failed'] ?? 0));
    }

    /**
     * How many scheduled tasks are late or failed on their last run.
     */
    public function problemScheduledTasks(): ?int
    {
        return once(fn (): ?int => $this->positiveOrNull(array_sum($this->scheduledTaskMonitor->problemTaskCounts())));
    }

    /**
     * How many queued jobs failed in the last 24 hours, as the queue page counts them.
     */
    public function failedJobs(): ?int
    {
        return once(fn (): ?int => $this->positiveOrNull(FailedJob::query()->failedSince(CarbonImmutable::now()->subDay())->count()));
    }

    /**
     * How many incidents nobody resolved and the highest severity among them.
     *
     * @return array{count: int, severity: MonitoringSeverity}|null
     */
    public function unresolvedIncidents(): ?array
    {
        return once(static function (): ?array {
            $severities = MonitoringIncident::query()->unresolved()->get(['id', 'severity'])
                ->map(static fn (MonitoringIncident $monitoringIncident): MonitoringSeverity => $monitoringIncident->severity);

            if ($severities->isEmpty()) {
                return null;
            }

            return [
                'count' => $severities->count(),
                'severity' => $severities->contains(MonitoringSeverity::Critical) ? MonitoringSeverity::Critical : MonitoringSeverity::Warning,
            ];
        });
    }

    /**
     * Turn a zero into null, so the navigation shows nothing instead of a zero.
     */
    private function positiveOrNull(int $count): ?int
    {
        return $count > 0 ? $count : null;
    }
}
