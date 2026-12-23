<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Widgets;

use App\Modules\Admin\Data\QueueMetricsData;
use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Enums\MonitoringSeverity;
use App\Modules\Admin\Filament\Concerns\FillsDashboardRows;
use App\Modules\Admin\Filament\Concerns\ReadsDashboardBackupSummary;
use App\Modules\Admin\Filament\Pages\Backups\BackupManagement;
use App\Modules\Admin\Filament\Pages\Health\HealthCheckResults;
use App\Modules\Admin\Filament\Pages\Queue\QueueMonitor;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\ScheduledTasks;
use App\Modules\Admin\Filament\Resources\Announcements\AnnouncementResource;
use App\Modules\Admin\Filament\Resources\Announcements\Widgets\AnnouncementsOverview;
use App\Modules\Admin\Filament\Resources\MonitoringIncidents\MonitoringIncidentResource;
use App\Modules\Admin\Filament\Resources\MonitoringIncidents\Tables\MonitoringIncidentsTable;
use App\Modules\Admin\Filament\Resources\Users\UserResource;
use App\Modules\Admin\Models\MonitoringIncident;
use App\Modules\Admin\Services\QueueMetrics;
use App\Modules\Admin\Services\ScheduledTaskMonitor;
use App\Modules\Announcement\Enums\AnnouncementReviewAction;
use App\Modules\Announcement\Models\Announcement;
use App\Modules\Announcement\Models\AnnouncementReview;
use App\Modules\User\Enums\AccountStatus;
use App\Modules\User\Models\AccountStatusChange;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Filament\Widgets\Widget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Override;
use Throwable;

/**
 * What is waiting for an administrator: announcements to review, accounts suspended in the last days, backup
 * problems, unresolved monitoring incidents, health checks with a warning or a failure in their latest run, late or failed scheduled tasks and queue
 * problems (failed jobs in the last day, a queue waiting over its limit, Horizon paused, inactive or unreachable).
 * Each section has its own permission, and a section with nothing pending is not shown.
 */
class NeedsAttentionWidget extends Widget
{
    use FillsDashboardRows;
    use ReadsDashboardBackupSummary;

    private const int SUSPENSION_DAYS = 7;

    private const int SUSPENSION_LIMIT = 5;

    private const int INCIDENT_LIMIT = 3;

    #[Override]
    protected string $view = 'admin::filament.widgets.needs-attention';

    #[Override]
    public static function canView(): bool
    {
        $authenticatedUser = auth('admin')->user();

        return $authenticatedUser instanceof User
            && (
                self::canReviewAnnouncements($authenticatedUser)
                || self::canSeeSuspensions($authenticatedUser)
                || self::canSeeBackups($authenticatedUser)
                || self::canSeeMonitoring($authenticatedUser)
            );
    }

    /**
     * The sections with something pending, or null for a section the administrator may not see or that is clear.
     *
     * @return array{
     *     announcements: array{pending: int, overdue: int, url: string|null}|null,
     *     suspensions: list<array{name: string, suspendedAt: CarbonImmutable|null, url: string|null}>|null,
     *     backups: array{problems: list<string>, unavailable: bool, url: string}|null,
     *     incidents: array{unresolved: int, incidents: list<array{target: string, severity: string, severityColor: string, since: string, openedAt: string, url: string}>, more: int, url: string}|null,
     *     healthChecks: array{failed: int, warning: int, url: string}|null,
     *     scheduledTasks: array{late: int, failed: int, url: string}|null,
     *     queue: array{failed: int, longWait: array{queue: string, seconds: int, limit: int}|null, status: string|null, unavailable: bool, url: string}|null,
     * }
     */
    public function getSections(): array
    {
        $authenticatedUser = auth('admin')->user();

        if (! $authenticatedUser instanceof User) {
            return ['announcements' => null, 'suspensions' => null, 'backups' => null, 'incidents' => null, 'healthChecks' => null, 'scheduledTasks' => null, 'queue' => null];
        }

        $canSeeMonitoring = self::canSeeMonitoring($authenticatedUser);

        return [
            'announcements' => self::canReviewAnnouncements($authenticatedUser) ? $this->announcementsToReview() : null,
            'suspensions' => self::canSeeSuspensions($authenticatedUser) ? $this->recentSuspensions() : null,
            'backups' => self::canSeeBackups($authenticatedUser) ? $this->backupsSection($authenticatedUser) : null,
            'incidents' => $canSeeMonitoring ? $this->incidentsSection() : null,
            'healthChecks' => $canSeeMonitoring ? $this->healthChecksSection() : null,
            'scheduledTasks' => $canSeeMonitoring ? $this->scheduledTasksSection() : null,
            'queue' => $canSeeMonitoring ? $this->queueSection() : null,
        ];
    }

    public function getReviewWaitWarningDays(): int
    {
        return AnnouncementsOverview::REVIEW_WAIT_WARNING_DAYS;
    }

    private static function canReviewAnnouncements(User $authenticatedUser): bool
    {
        return $authenticatedUser->can(AdminPermission::AdminAnnouncementsReview->value);
    }

    private static function canSeeSuspensions(User $authenticatedUser): bool
    {
        return Gate::forUser($authenticatedUser)->allows('viewAny', User::class);
    }

    private static function canSeeBackups(User $authenticatedUser): bool
    {
        return $authenticatedUser->can(AdminPermission::AdminBackupsView->value);
    }

    private static function canSeeMonitoring(User $authenticatedUser): bool
    {
        return $authenticatedUser->can(AdminPermission::AdminMonitoringView->value);
    }

    /**
     * How many announcements wait for review and how many of them were last submitted longer ago than the warning
     * threshold of the announcements section.
     *
     * @return array{pending: int, overdue: int, url: string|null}|null
     */
    private function announcementsToReview(): ?array
    {
        $pendingCount = Announcement::query()->inReview()->count();

        if ($pendingCount === 0) {
            return null;
        }

        $warningDate = CarbonImmutable::now()->subDays(AnnouncementsOverview::REVIEW_WAIT_WARNING_DAYS);

        $overdueCount = AnnouncementReview::query()
            ->whereIn('action', AnnouncementReviewAction::submissionValues())
            ->whereIn('announcement_id', Announcement::query()->inReview()->select('id'))
            ->toBase()
            ->groupBy('announcement_id')
            ->selectRaw('MAX(created_at) as submitted_at')
            ->pluck('submitted_at')
            ->filter(static fn (mixed $submittedAt): bool => \is_string($submittedAt)
                && CarbonImmutable::parse($submittedAt)->lessThanOrEqualTo($warningDate))
            ->count();

        return [
            'pending' => $pendingCount,
            'overdue' => $overdueCount,
            'url' => AnnouncementResource::canViewAny() ? AnnouncementResource::getUrl('index', panel: 'admin') : null,
        ];
    }

    /**
     * The latest suspensions of the last days whose account is still suspended, with the account loaded in the same
     * query batch.
     *
     * @return list<array{name: string, suspendedAt: CarbonImmutable|null, url: string|null}>|null
     */
    private function recentSuspensions(): ?array
    {
        $suspensions = AccountStatusChange::query()
            ->with('user')
            ->where('status', AccountStatus::Suspended->value)
            ->where('created_at', '>=', CarbonImmutable::now()->subDays(self::SUSPENSION_DAYS))
            ->whereHas('user', static fn (Builder $query): Builder => $query->where('status', AccountStatus::Suspended->value))
            ->latest()
            ->latest('id')
            ->limit(self::SUSPENSION_LIMIT)
            ->get();

        if ($suspensions->isEmpty()) {
            return null;
        }

        return array_values(array_map(static function (AccountStatusChange $accountStatusChange): array {
            $user = $accountStatusChange->user;

            return [
                'name' => $user->name,
                'suspendedAt' => $accountStatusChange->created_at,
                'url' => UserResource::canView($user) ? UserResource::getUrl('view', ['record' => $user], panel: 'admin') : null,
            ];
        }, $suspensions->all()));
    }

    /**
     * The backup problems, or the notice that the backup status could not be read; null when backups are healthy.
     *
     * @return array{problems: list<string>, unavailable: bool, url: string}|null
     */
    private function backupsSection(User $authenticatedUser): ?array
    {
        $backupsUrl = BackupManagement::getUrl(panel: 'admin');

        try {
            $problems = $this->backupProblems($this->backupSummary($authenticatedUser));
        } catch (Throwable $throwable) {
            report($throwable);

            return ['problems' => [], 'unavailable' => true, 'url' => $backupsUrl];
        }

        return $problems === [] ? null : ['problems' => $problems, 'unavailable' => false, 'url' => $backupsUrl];
    }

    /**
     * How many incidents nobody resolved, the first three (the critical ones before, then the newest) with when each
     * one opened, and how many more there are; null when there is none.
     *
     * @return array{unresolved: int, incidents: list<array{target: string, severity: string, severityColor: string, since: string, openedAt: string, url: string}>, more: int, url: string}|null
     */
    private function incidentsSection(): ?array
    {
        $unresolvedCount = MonitoringIncident::query()->unresolved()->count();

        if ($unresolvedCount === 0) {
            return null;
        }

        $incidents = MonitoringIncident::query()
            ->unresolved()
            ->orderByRaw('severity = ? desc', [MonitoringSeverity::Critical->value])
            ->latest('opened_at')
            ->latest('id')
            ->limit(self::INCIDENT_LIMIT)
            ->get();

        return [
            'unresolved' => $unresolvedCount,
            'incidents' => array_values(array_map(static fn (MonitoringIncident $monitoringIncident): array => [
                'target' => $monitoringIncident->targetLabel(),
                'severity' => $monitoringIncident->severity->label(),
                'severityColor' => MonitoringIncidentsTable::severityColor($monitoringIncident->severity),
                'since' => $monitoringIncident->opened_at->diffForHumans(),
                'openedAt' => TranslatedText::of('admin/dashboard.needs_attention.incidents.opened_at', [
                    'date' => $monitoringIncident->opened_at->translatedFormat(TranslatedText::of('admin/incidents.date_format')),
                ]),
                'url' => MonitoringIncidentResource::getUrl('view', ['record' => $monitoringIncident], panel: 'admin'),
            ], $incidents->all())),
            'more' => max(0, $unresolvedCount - self::INCIDENT_LIMIT),
            'url' => MonitoringIncidentResource::getUrl('index', panel: 'admin'),
        ];
    }

    /**
     * How many checks failed or warned in the latest stored health check run; null when there is no run or every
     * check was healthy.
     *
     * @return array{failed: int, warning: int, url: string}|null
     */
    private function healthChecksSection(): ?array
    {
        $healthCheckCounts = SystemHealthWidget::latestHealthCheckCounts();

        if ($healthCheckCounts === null || $healthCheckCounts['failed'] + $healthCheckCounts['warning'] === 0) {
            return null;
        }

        return [
            'failed' => $healthCheckCounts['failed'],
            'warning' => $healthCheckCounts['warning'],
            'url' => HealthCheckResults::getUrl(panel: 'admin'),
        ];
    }

    /**
     * How many scheduled tasks are late or failed on their last run; null when every task is on time.
     *
     * @return array{late: int, failed: int, url: string}|null
     */
    private function scheduledTasksSection(): ?array
    {
        $problemTaskCounts = resolve(ScheduledTaskMonitor::class)->problemTaskCounts();

        if ($problemTaskCounts['late'] + $problemTaskCounts['failed'] === 0) {
            return null;
        }

        return [...$problemTaskCounts, 'url' => ScheduledTasks::getUrl(panel: 'admin')];
    }

    /**
     * The queue's problems: the jobs that failed in the last day, the queue that waits the longest when it is over
     * its limit, and Horizon when it is paused, inactive or its Redis does not answer; null when there is none.
     *
     * @return array{failed: int, longWait: array{queue: string, seconds: int, limit: int}|null, status: string|null, unavailable: bool, url: string}|null
     */
    private function queueSection(): ?array
    {
        $queueMetricsData = resolve(QueueMetrics::class)->current();

        $longWait = null;

        foreach ($queueMetricsData->queues as $queue) {
            if ($queue['exceedsWaitLimit'] && $queue['waitLimitSeconds'] !== null && ($longWait === null || $queue['waitSeconds'] > $longWait['seconds'])) {
                $longWait = ['queue' => $queue['name'], 'seconds' => $queue['waitSeconds'], 'limit' => $queue['waitLimitSeconds']];
            }
        }

        $status = \in_array($queueMetricsData->status, [QueueMetricsData::STATUS_PAUSED, QueueMetricsData::STATUS_INACTIVE], true)
            ? $queueMetricsData->status
            : null;

        if ($queueMetricsData->failedJobsInLastDay === 0 && $longWait === null && $status === null && $queueMetricsData->available) {
            return null;
        }

        return [
            'failed' => $queueMetricsData->failedJobsInLastDay,
            'longWait' => $longWait,
            'status' => $status,
            'unavailable' => ! $queueMetricsData->available,
            'url' => QueueMonitor::getUrl(panel: 'admin'),
        ];
    }
}
