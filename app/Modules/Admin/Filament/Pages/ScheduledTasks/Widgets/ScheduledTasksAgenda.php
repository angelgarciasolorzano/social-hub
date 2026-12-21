<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Pages\ScheduledTasks\Widgets;

use App\Modules\Admin\Data\ScheduledTaskDayPlanData;
use App\Modules\Admin\Enums\AdminPermission;
use App\Modules\Admin\Enums\ScheduledTaskRunSlotStatus;
use App\Modules\Admin\Filament\Concerns\FormatsLocalizedNumbers;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Pages\ViewScheduledTask;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Tables\ScheduledTasksTable;
use App\Modules\Admin\Services\ScheduledTaskDayPlan;
use App\Modules\User\Models\User;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;
use Override;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;

/**
 * Today's agenda of the scheduled tasks: one row per task over the 24 hours of the day, with what ran, what did not
 * run and what comes next, and the tasks that run many times a day in a group of their own, hour by hour. On a narrow
 * screen the rows become a list ordered by time. It refreshes every minute.
 *
 * @phpstan-import-type PlanMark from ScheduledTaskDayPlanData
 * @phpstan-import-type PlannedTask from ScheduledTaskDayPlanData
 *
 * @phpstan-type Tone 'success'|'danger'|'warning'|'gray'
 * @phpstan-type Result array{key: string, label: string, icon: Heroicon|null, tone: Tone}
 * @phpstan-type Task array{id: int, label: string, url: string}
 * @phpstan-type TaskMark array{position: float, time: string, timeSide: 'after'|'before'|null, text: string, result: Result}
 * @phpstan-type HourMark array{column: int, text: string, result: Result}
 * @phpstan-type TaskRow array{task: Task, marks: list<TaskMark>}
 * @phpstan-type FrequentTaskRow array{task: Task, marks: list<HourMark>, summary: string}
 * @phpstan-type Moment array{position: float, label: string}
 */
class ScheduledTasksAgenda extends Widget
{
    use FormatsLocalizedNumbers;

    private const string TIME_FORMAT = 'H:i';

    private const int AXIS_STEP_IN_HOURS = 3;

    /**
     * The room the time of a mark needs next to it, as a percentage of the day, so it never covers another mark.
     */
    private const int TIME_LABEL_WIDTH = 12;

    #[Override]
    protected static bool $isLazy = false;

    #[Override]
    protected int|string|array $columnSpan = 'full';

    #[Override]
    protected string $view = 'admin::filament.scheduled-tasks.scheduled-tasks-agenda';

    #[Override]
    public static function canView(): bool
    {
        $authenticatedUser = Filament::auth()->user();

        return $authenticatedUser instanceof User
            && $authenticatedUser->can(AdminPermission::AdminMonitoringView->value);
    }

    /**
     * Everything the view draws. Positions are percentages of the day; the legend only holds the results in use.
     *
     * @return array{now: Moment, axis: list<Moment>, tasks: list<TaskRow>, frequentTasks: list<FrequentTaskRow>, legend: list<Result>}
     */
    public function getAgenda(): array
    {
        $scheduledTaskDayPlanData = resolve(ScheduledTaskDayPlan::class)->today();
        $startsAt = CarbonImmutable::parse($scheduledTaskDayPlanData->startsAt);
        $now = CarbonImmutable::parse($scheduledTaskDayPlanData->now);

        $tasks = array_map(fn (array $plannedTask): array => $this->taskRow($plannedTask, $startsAt), $scheduledTaskDayPlanData->tasks);
        $frequentTasks = array_map($this->frequentTaskRow(...), $scheduledTaskDayPlanData->frequentTasks);

        return [
            'now' => [
                'position' => $this->position($now, $startsAt),
                'label' => TranslatedText::of('admin/scheduled-tasks.agenda.now', ['time' => $now->format(self::TIME_FORMAT)]),
            ],
            'axis' => array_map(
                static fn (int $hour): array => ['position' => round($hour / 24 * 100, 2), 'label' => \sprintf('%02d:00', $hour)],
                range(0, 24 - self::AXIS_STEP_IN_HOURS, self::AXIS_STEP_IN_HOURS),
            ),
            'tasks' => $tasks,
            'frequentTasks' => $frequentTasks,
            'legend' => $this->legend([...$scheduledTaskDayPlanData->tasks, ...$scheduledTaskDayPlanData->frequentTasks]),
        ];
    }

    /**
     * Every mark of the given rows with its task, ordered by time, for the list of the narrow screens.
     *
     * @param  list<TaskRow>  $taskRows
     * @return list<array{task: Task, mark: TaskMark}>
     */
    public function getMarksByTime(array $taskRows): array
    {
        $marks = [];

        foreach ($taskRows as $taskRow) {
            foreach ($taskRow['marks'] as $mark) {
                $marks[] = ['task' => $taskRow['task'], 'mark' => $mark];
            }
        }

        usort($marks, static fn (array $first, array $second): int => $first['mark']['position'] <=> $second['mark']['position']);

        return $marks;
    }

    /**
     * @param  PlannedTask  $plannedTask
     * @return TaskRow
     */
    private function taskRow(array $plannedTask, CarbonImmutable $startsAt): array
    {
        $task = $this->task($plannedTask);
        $positions = array_map(fn (array $mark): float => $this->position(CarbonImmutable::parse($mark['at']), $startsAt), $plannedTask['marks']);

        return [
            'task' => $task,
            'marks' => array_map(function (array $mark) use ($task, $startsAt, $positions): array {
                $dueAt = CarbonImmutable::parse($mark['at']);
                $time = $dueAt->format(self::TIME_FORMAT);
                $result = $this->result($mark['status']);
                $position = $this->position($dueAt, $startsAt);

                return [
                    'position' => $position,
                    'time' => $time,
                    'timeSide' => $this->timeSide($position, $positions),
                    'text' => $this->markText($task['label'], $time, $result['label']),
                    'result' => $result,
                ];
            }, $plannedTask['marks']),
        ];
    }

    /**
     * Where the time of a mark goes: after it, before it at the end of the day, or nowhere when the next mark on that
     * side is too close.
     *
     * @param  list<float>  $positions  The positions of every mark of the task.
     * @return 'after'|'before'|null
     */
    private function timeSide(float $position, array $positions): ?string
    {
        $isAtTheEnd = $position + self::TIME_LABEL_WIDTH > 100;

        foreach ($positions as $otherPosition) {
            $distance = $isAtTheEnd ? $position - $otherPosition : $otherPosition - $position;

            if ($distance > 0 && $distance < self::TIME_LABEL_WIDTH * ($isAtTheEnd ? 2 : 1)) {
                return null;
            }
        }

        return $isAtTheEnd ? 'before' : 'after';
    }

    /**
     * @param  PlannedTask  $plannedTask
     * @return FrequentTaskRow
     */
    private function frequentTaskRow(array $plannedTask): array
    {
        $task = $this->task($plannedTask);

        return [
            'task' => $task,
            'marks' => array_map(function (array $mark) use ($task): array {
                $hour = CarbonImmutable::parse($mark['at']);
                $result = $this->result($mark['status']);
                $range = TranslatedText::of('admin/scheduled-tasks.agenda.hour', [
                    'from' => $hour->format(self::TIME_FORMAT),
                    'until' => $hour->addHour()->format(self::TIME_FORMAT),
                ]);

                return [
                    'column' => $hour->hour + 1,
                    'text' => $this->markText($task['label'], $range, $mark['runs'] > 0
                        ? $result['label'].', '.$this->countText('runs_in_hour', $mark['runs'])
                        : $result['label']),
                    'result' => $result,
                ];
            }, $plannedTask['marks']),
            'summary' => $this->frequentSummary($plannedTask['marks']),
        ];
    }

    /**
     * The runs of the day of a frequent task and, when there are any, its hours with failures and without runs.
     *
     * @param  list<PlanMark>  $marks
     */
    private function frequentSummary(array $marks): string
    {
        $statuses = array_column($marks, 'status');
        $failedHours = \count(array_keys($statuses, ScheduledTaskRunSlotStatus::Failed, true));
        $missedHours = \count(array_keys($statuses, ScheduledTaskRunSlotStatus::Missed, true));

        return implode(' · ', array_filter([
            $this->countText('runs_today', array_sum(array_column($marks, 'runs'))),
            $failedHours > 0 ? $this->countText('failed_hours', $failedHours) : null,
            $missedHours > 0 ? $this->countText('missed_hours', $missedHours) : null,
        ], static fn (?string $text): bool => $text !== null));
    }

    /**
     * @param  PlannedTask  $plannedTask
     * @return Task
     */
    private function task(array $plannedTask): array
    {
        $monitoredScheduledTask = new MonitoredScheduledTask(['name' => $plannedTask['name']]);

        return [
            'id' => $plannedTask['id'],
            'label' => ScheduledTasksTable::taskLabel($monitoredScheduledTask),
            'url' => ViewScheduledTask::getUrl(['task' => $plannedTask['id']], panel: 'admin'),
        ];
    }

    /**
     * The name, the icon and the tone of a status. A run still to come has no icon: the view draws an empty mark.
     *
     * @return Result
     */
    private function result(?ScheduledTaskRunSlotStatus $scheduledTaskRunSlotStatus): array
    {
        return [
            'key' => $scheduledTaskRunSlotStatus->value ?? 'upcoming',
            'label' => $scheduledTaskRunSlotStatus?->label() ?? TranslatedText::of('admin/scheduled-tasks.agenda.upcoming'),
            'icon' => $scheduledTaskRunSlotStatus?->icon(),
            'tone' => $scheduledTaskRunSlotStatus?->tone() ?? 'gray',
        ];
    }

    /**
     * The results that appear in the given tasks, in the order of the enum and the runs to come last.
     *
     * @param  list<PlannedTask>  $plannedTasks
     * @return list<Result>
     */
    private function legend(array $plannedTasks): array
    {
        $statuses = array_column(array_merge(...array_column($plannedTasks, 'marks')), 'status');

        return array_map($this->result(...), array_values(array_filter(
            [...ScheduledTaskRunSlotStatus::cases(), null],
            static fn (?ScheduledTaskRunSlotStatus $scheduledTaskRunSlotStatus): bool => \in_array($scheduledTaskRunSlotStatus, $statuses, true),
        )));
    }

    private function markText(string $taskLabel, string $time, string $result): string
    {
        return TranslatedText::of('admin/scheduled-tasks.agenda.mark', ['task' => $taskLabel, 'time' => $time, 'result' => $result]);
    }

    private function countText(string $key, int $count): string
    {
        return trans_choice("admin/scheduled-tasks.agenda.{$key}", $count, ['count' => self::formattedNumber($count)]);
    }

    private function position(CarbonImmutable $moment, CarbonImmutable $startsAt): float
    {
        return round($startsAt->diffInMinutes($moment) / 1440 * 100, 2);
    }
}
