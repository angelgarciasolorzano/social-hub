<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\ScheduledTasks\Widgets;

use App\Modules\Admin\Data\ScheduledTasksSummaryData;
use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Filament\Concerns\DrawsTrendLines;
use App\Modules\Admin\Filament\Concerns\FormatsLocalizedNumbers;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Pages\ViewScheduledTask;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\ScheduledTasks;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Tables\ScheduledTasksTable;
use App\Modules\Admin\Services\ScheduledTaskMonitor;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;
use Illuminate\Support\Str;
use Override;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;

/**
 * The summary above the scheduled tasks table: what needs attention first, how many tasks are in each status, and
 * the next run, the runs and the failures. It lives with its page, outside `Filament/Widgets/`, so the dashboard does
 * not discover it. It refreshes every minute, because it says how long until the next run.
 *
 * @phpstan-import-type TaskMoment from ScheduledTasksSummaryData
 *
 * @phpstan-type StatusCount array{key: string, label: string, count: int, icon: Heroicon, tone: 'success'|'danger'|'warning'|'gray'}
 * @phpstan-type Problem array{key: string, title: string, detail: string|null, icon: Heroicon, tone: 'danger'|'warning', link: array{label: string, url: string}}
 * @phpstan-type Fact array{key: string, label: string, value: string, tone: 'danger'|'gray', task: array{label: string, url: string}|null, note: string|null, trendPoints: string|null}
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
    public const array STATUS_STYLES = [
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
     * The number of monitored tasks, the problems, how many tasks are in each status and the facts under them.
     * Without monitored tasks there are no facts.
     *
     * @return array{description: string, problems: list<Problem>, statuses: list<StatusCount>, facts: list<Fact>}
     */
    public function getSummary(): array
    {
        $scheduledTasksSummaryData = resolve(ScheduledTaskMonitor::class)->summary();

        return [
            'description' => $this->countText('monitored', $scheduledTasksSummaryData->monitoredCount),
            'problems' => array_values(array_filter([
                $this->problem($scheduledTasksSummaryData, ScheduledTaskMonitor::STATUS_FAILED, 'danger'),
                $this->problem($scheduledTasksSummaryData, ScheduledTaskMonitor::STATUS_LATE, 'warning'),
            ])),
            'statuses' => $this->statuses($scheduledTasksSummaryData),
            'facts' => $scheduledTasksSummaryData->monitoredCount === 0 ? [] : [
                $this->nextRunFact($scheduledTasksSummaryData),
                $this->runsFact($scheduledTasksSummaryData),
                $this->failuresFact($scheduledTasksSummaryData),
            ],
        ];
    }

    /**
     * How many tasks are in the given problem status, the one that has been in it the longest and a link to the table
     * with only those tasks, or null when there is none.
     *
     * @param  ScheduledTaskMonitor::STATUS_FAILED|ScheduledTaskMonitor::STATUS_LATE  $status
     * @param  'danger'|'warning'  $tone
     * @return Problem|null
     */
    private function problem(ScheduledTasksSummaryData $scheduledTasksSummaryData, string $status, string $tone): ?array
    {
        $count = $scheduledTasksSummaryData->statusCounts[$status] ?? 0;

        if ($count === 0) {
            return null;
        }

        $longestProblem = $scheduledTasksSummaryData->longestProblems[$status] ?? null;

        return [
            'key' => $status,
            'title' => $this->countText("problems.{$status}.title", $count),
            'detail' => $longestProblem === null ? null : $this->countText("problems.{$status}.longest", $count, [
                'task' => $this->taskLabel($longestProblem),
                'date' => $this->date($longestProblem),
            ]),
            'icon' => self::STATUS_STYLES[$status]['icon'],
            'tone' => $tone,
            'link' => [
                'label' => $this->countText("problems.{$status}.link", $count),
                'url' => ScheduledTasks::filteredTableUrl($status),
            ],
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
     * How long until the next run, of which task and when.
     *
     * @return Fact
     */
    private function nextRunFact(ScheduledTasksSummaryData $scheduledTasksSummaryData): array
    {
        $nextRun = $scheduledTasksSummaryData->nextRun;

        return [
            'key' => 'next_run',
            'label' => TranslatedText::of('admin/scheduled-tasks.overview.next_run'),
            'value' => $nextRun === null
                ? TranslatedText::of('admin/scheduled-tasks.never_scheduled')
                : Str::ucfirst(CarbonImmutable::parse($nextRun['at'])->diffForHumans()),
            'tone' => 'gray',
            'task' => $this->taskLink($nextRun),
            'note' => $nextRun === null ? null : $this->date($nextRun),
            'trendPoints' => null,
        ];
    }

    /**
     * The runs of the last day, with the share of the last week's runs that ended well.
     *
     * @return Fact
     */
    private function runsFact(ScheduledTasksSummaryData $scheduledTasksSummaryData): array
    {
        $runsInLastWeek = $scheduledTasksSummaryData->runsInLastWeek;

        return [
            'key' => 'runs',
            'label' => TranslatedText::of('admin/scheduled-tasks.overview.runs_in_last_day'),
            'value' => self::formattedNumber($scheduledTasksSummaryData->runsInLastDay),
            'tone' => 'gray',
            'task' => null,
            'note' => $runsInLastWeek === 0
                ? TranslatedText::of('admin/scheduled-tasks.overview.no_runs_in_last_week')
                : TranslatedText::of('admin/scheduled-tasks.overview.success_rate', [
                    'percentage' => self::formattedPercentage($this->successRate($runsInLastWeek, $scheduledTasksSummaryData->failuresInLastWeek)),
                ]),
            'trendPoints' => $this->trendPointsOrNull($scheduledTasksSummaryData->runsTrend),
        ];
    }

    /**
     * The failures of the last week, with the task of the latest one.
     *
     * @return Fact
     */
    private function failuresFact(ScheduledTasksSummaryData $scheduledTasksSummaryData): array
    {
        $lastFailure = $scheduledTasksSummaryData->lastFailure;

        return [
            'key' => 'failures',
            'label' => TranslatedText::of('admin/scheduled-tasks.overview.failures_in_last_week'),
            'value' => self::formattedNumber($scheduledTasksSummaryData->failuresInLastWeek),
            'tone' => $scheduledTasksSummaryData->failuresInLastWeek > 0 ? 'danger' : 'gray',
            'task' => $this->taskLink($lastFailure),
            'note' => $lastFailure === null
                ? TranslatedText::of('admin/scheduled-tasks.overview.no_failures')
                : TranslatedText::of('admin/scheduled-tasks.overview.last_failure', [
                    'time' => CarbonImmutable::parse($lastFailure['at'])->diffForHumans(),
                ]),
            'trendPoints' => $this->trendPointsOrNull($scheduledTasksSummaryData->failuresTrend),
        ];
    }

    /**
     * The percentage of runs that ended well, rounded down to one decimal, so a single failure never shows as 100 %.
     */
    private function successRate(int $runCount, int $failureCount): float
    {
        return floor(($runCount - $failureCount) / $runCount * 1_000) / 10;
    }

    /**
     * @param  TaskMoment  $taskMoment
     */
    private function taskLabel(array $taskMoment): string
    {
        return ScheduledTasksTable::taskLabel(new MonitoredScheduledTask(['name' => $taskMoment['taskName']]));
    }

    /**
     * The name of the task with a link to its detail page.
     *
     * @param  TaskMoment|null  $taskMoment
     * @return array{label: string, url: string}|null
     */
    private function taskLink(?array $taskMoment): ?array
    {
        return $taskMoment === null ? null : [
            'label' => $this->taskLabel($taskMoment),
            'url' => ViewScheduledTask::getUrl(['task' => $taskMoment['taskId']]),
        ];
    }

    /**
     * @param  TaskMoment  $taskMoment
     */
    private function date(array $taskMoment): string
    {
        return CarbonImmutable::parse($taskMoment['at'])->translatedFormat(TranslatedText::of('admin/scheduled-tasks.date_format'));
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
