<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\ScheduledTasks\Widgets;

use App\Modules\Admin\Data\ScheduledTasksSummaryData;
use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Filament\Concerns\DrawsTrendLines;
use App\Modules\Admin\Filament\Concerns\FormatsLocalizedNumbers;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Tables\ScheduledTasksTable;
use App\Modules\Admin\Services\ScheduledTaskMonitor;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;
use Override;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;

/**
 * The summary above the scheduled tasks table: how many tasks are in each status, with the problems first, and a
 * line with the next task due, the runs of the last day and the failures of the last week. It lives with its page,
 * outside `Filament/Widgets/`, so the dashboard does not discover it.
 *
 * @phpstan-type StatusCount array{key: string, label: string, count: int, icon: Heroicon, tone: 'success'|'danger'|'warning'|'gray'}
 * @phpstan-type Fact array{key: string, text: string, icon: Heroicon, tone: 'danger'|'gray', trendPoints: string|null}
 */
class ScheduledTasksOverview extends Widget
{
    use DrawsTrendLines;
    use FormatsLocalizedNumbers;

    /**
     * The icon and the tone of each status. Only a status that needs attention has a warning color.
     *
     * @var array<value-of<ScheduledTaskMonitor::STATUSES>, array{icon: Heroicon, tone: 'success'|'danger'|'warning'|'gray'}>
     */
    private const array STATUS_STYLES = [
        ScheduledTaskMonitor::STATUS_FAILED => ['icon' => Heroicon::OutlinedXCircle, 'tone' => 'danger'],
        ScheduledTaskMonitor::STATUS_LATE => ['icon' => Heroicon::OutlinedClock, 'tone' => 'warning'],
        ScheduledTaskMonitor::STATUS_RUNNING => ['icon' => Heroicon::OutlinedArrowPath, 'tone' => 'gray'],
        ScheduledTaskMonitor::STATUS_SKIPPED => ['icon' => Heroicon::OutlinedForward, 'tone' => 'gray'],
        ScheduledTaskMonitor::STATUS_FINISHED => ['icon' => Heroicon::OutlinedCheckCircle, 'tone' => 'success'],
        ScheduledTaskMonitor::STATUS_NEVER_RAN => ['icon' => Heroicon::OutlinedPauseCircle, 'tone' => 'gray'],
    ];

    /**
     * The summary takes a few queries, so it renders with the page instead of popping in after it.
     */
    #[Override]
    protected static bool $isLazy = false;

    #[Override]
    protected int|string|array $columnSpan = 'full';

    #[Override]
    protected string $view = 'admin::filament.scheduled-tasks.scheduled-tasks-overview';

    #[Override]
    public static function canView(): bool
    {
        $authenticatedUser = Filament::auth()->user();

        return $authenticatedUser instanceof User
            && $authenticatedUser->can(AdminPermission::AdminMonitoringView->value);
    }

    /**
     * The number of monitored tasks, how many are in each status and the facts under them. Without monitored tasks
     * there are no facts.
     *
     * @return array{description: string, statuses: list<StatusCount>, facts: list<Fact>}
     */
    public function getSummary(): array
    {
        $scheduledTasksSummaryData = resolve(ScheduledTaskMonitor::class)->summary();

        return [
            'description' => $this->countText('monitored', $scheduledTasksSummaryData->monitoredCount),
            'statuses' => $this->statuses($scheduledTasksSummaryData),
            'facts' => $scheduledTasksSummaryData->monitoredCount === 0 ? [] : array_values(array_filter([
                $this->nextTaskFact($scheduledTasksSummaryData),
                $this->runsFact($scheduledTasksSummaryData),
                $this->failuresFact($scheduledTasksSummaryData),
            ])),
        ];
    }

    /**
     * @return list<StatusCount>
     */
    private function statuses(ScheduledTasksSummaryData $scheduledTasksSummaryData): array
    {
        $statuses = [];

        foreach (self::STATUS_STYLES as $status => $style) {
            $count = $scheduledTasksSummaryData->statusCounts[$status] ?? 0;

            $statuses[] = [
                'key' => $status,
                'label' => trans_choice("admin/scheduled-tasks.overview.statuses.{$status}", $count),
                'count' => $count,
                ...$style,
            ];
        }

        return $statuses;
    }

    /**
     * The name of the next task due, how long until it runs and the exact time, or null when no task is due.
     *
     * @return Fact|null
     */
    private function nextTaskFact(ScheduledTasksSummaryData $scheduledTasksSummaryData): ?array
    {
        if ($scheduledTasksSummaryData->nextTaskName === null || $scheduledTasksSummaryData->nextRunAt === null) {
            return null;
        }

        $nextRunAt = CarbonImmutable::parse($scheduledTasksSummaryData->nextRunAt);

        return [
            'key' => 'next_task',
            'text' => TranslatedText::of('admin/scheduled-tasks.overview.next_task', [
                'task' => ScheduledTasksTable::taskLabel(new MonitoredScheduledTask(['name' => $scheduledTasksSummaryData->nextTaskName])),
                'time' => $nextRunAt->diffForHumans(),
                'date' => $nextRunAt->translatedFormat(TranslatedText::of('admin/scheduled-tasks.date_format')),
            ]),
            'icon' => Heroicon::OutlinedCalendar,
            'tone' => 'gray',
            'trendPoints' => null,
        ];
    }

    /**
     * @return Fact
     */
    private function runsFact(ScheduledTasksSummaryData $scheduledTasksSummaryData): array
    {
        return [
            'key' => 'runs',
            'text' => $this->countText('runs_in_last_day', $scheduledTasksSummaryData->runsInLastDay),
            'icon' => Heroicon::OutlinedPlayCircle,
            'tone' => 'gray',
            'trendPoints' => $this->trendPointsOrNull($scheduledTasksSummaryData->runsTrend),
        ];
    }

    /**
     * @return Fact
     */
    private function failuresFact(ScheduledTasksSummaryData $scheduledTasksSummaryData): array
    {
        return [
            'key' => 'failures',
            'text' => $this->countText('failures_in_last_week', $scheduledTasksSummaryData->failuresInLastWeek, [
                'tasks' => $this->countText('failed_tasks', $scheduledTasksSummaryData->failedTaskCount),
            ]),
            'icon' => Heroicon::OutlinedExclamationTriangle,
            'tone' => $scheduledTasksSummaryData->failuresInLastWeek > 0 ? 'danger' : 'gray',
            'trendPoints' => $this->trendPointsOrNull($scheduledTasksSummaryData->failuresTrend),
        ];
    }

    /**
     * The points of the trend line, or null when every day is zero: a flat line says nothing.
     *
     * @param  list<float>  $trend
     */
    private function trendPointsOrNull(array $trend): ?string
    {
        return array_sum($trend) > 0 ? self::trendPoints($trend) : null;
    }

    /**
     * @param  array<string, string>  $replacements
     */
    private function countText(string $key, int $count, array $replacements = []): string
    {
        return trans_choice("admin/scheduled-tasks.overview.{$key}", $count, [
            'count' => self::formattedNumber($count),
            ...$replacements,
        ]);
    }
}
