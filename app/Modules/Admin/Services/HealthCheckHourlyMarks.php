<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Enums\HealthCheckStatus;
use App\Support\Translation\TranslatedText;
use Carbon\CarbonImmutable;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Spatie\Health\Models\HealthCheckResultHistoryItem;
use stdClass;

/**
 * One mark per hour of the last 24 for each health check with runs in them, as a row of marks takes it: the worst
 * result of the hour, where a crashed run counts as a failure and a skipped one does not count, and `NoData` for an
 * hour without counted runs. The checks with a warning or a failure come first, and the others are only counted.
 * Every check is read with one grouped query.
 *
 * @phpstan-type HourMark array{
 *     date: string,
 *     result: array{label: string, icon: Heroicon, tone: 'success'|'danger'|'warning'|'gray'},
 *     details: list<string>,
 * }
 * @phpstan-type HourlyRow array{checkName: string, label: string, worstStatus: HealthCheckStatus, marks: list<HourMark>}
 */
final readonly class HealthCheckHourlyMarks
{
    /**
     * How many hours the marks cover, the current one included.
     */
    public const int HOURS = 24;

    public function __construct(private HealthCheckTexts $healthCheckTexts) {}

    /**
     * The rows of the checks that warned or failed in the last hours, the most serious first, and how many checks
     * ran without a problem.
     *
     * @return array{rows: list<HourlyRow>, healthyCount: int}
     */
    public function forLastHours(): array
    {
        $firstHour = CarbonImmutable::now()->startOfHour()->subHours(self::HOURS - 1);
        $hours = array_map(static fn (int $hourIndex): CarbonImmutable => $firstHour->addHours($hourIndex), range(0, self::HOURS - 1));
        $rows = [];
        $healthyCount = 0;

        foreach ($this->hourlyCounts($firstHour) as $checkName => $countsByHour) {
            $hourCounts = array_map(static fn (CarbonImmutable $hour): array => $countsByHour[$hour->format('Y-m-d H')] ?? [], $hours);
            $statuses = array_map($this->worstStatus(...), $hourCounts);

            $worstStatus = $this->mostSerious($statuses);

            if (! $worstStatus->needsAttention()) {
                $healthyCount++;

                continue;
            }

            $marks = [];

            foreach ($hours as $hourIndex => $hour) {
                $marks[] = $this->mark($hour, $statuses[$hourIndex], $hourCounts[$hourIndex]);
            }

            $rows[] = [
                'checkName' => $checkName,
                'label' => $this->healthCheckTexts->label($checkName, $checkName),
                'worstStatus' => $worstStatus,
                'marks' => $marks,
            ];
        }

        usort($rows, static fn (array $first, array $second): int => [$second['worstStatus']->severity(), $first['label']] <=> [$first['worstStatus']->severity(), $second['label']]);

        return ['rows' => $rows, 'healthyCount' => $healthyCount];
    }

    /**
     * The runs of each check per hour (`Y-m-d H`) and stored status since the first hour.
     *
     * @return array<string, array<string, array<string, int>>>
     */
    private function hourlyCounts(CarbonImmutable $firstHour): array
    {
        $counts = [];

        /** @var Collection<int, object{check_name: string, day: string, hour: int|string, status: string, runs: int|string}&stdClass> $rows */
        $rows = HealthCheckResultHistoryItem::query()
            ->where('created_at', '>=', $firstHour)
            ->toBase()
            ->selectRaw('check_name, DATE(created_at) as day, HOUR(created_at) as hour, status, COUNT(*) as runs')
            ->groupByRaw('check_name, DATE(created_at), HOUR(created_at), status')
            ->get();

        foreach ($rows as $row) {
            $hourKey = \sprintf('%s %02d', $row->day, (int) $row->hour);
            $counts[$row->check_name][$hourKey][$row->status] = (int) $row->runs;
        }

        return $counts;
    }

    /**
     * The worst result of an hour's runs: a crashed run is a failure, a skipped one does not count, and an hour
     * without counted runs has no data.
     *
     * @param  array<string, int>  $statusCounts
     */
    private function worstStatus(array $statusCounts): HealthCheckStatus
    {
        $statuses = [];

        foreach (array_keys($statusCounts) as $storedStatus) {
            $healthCheckStatus = HealthCheckStatus::fromStored($storedStatus);

            if ($healthCheckStatus !== HealthCheckStatus::Skipped && $healthCheckStatus !== HealthCheckStatus::NoData) {
                $statuses[] = $healthCheckStatus === HealthCheckStatus::Crashed ? HealthCheckStatus::Failed : $healthCheckStatus;
            }
        }

        return $statuses === [] ? HealthCheckStatus::NoData : $this->mostSerious($statuses);
    }

    /**
     * @param  list<HealthCheckStatus>  $statuses
     */
    private function mostSerious(array $statuses): HealthCheckStatus
    {
        $mostSerious = HealthCheckStatus::Ok;

        foreach ($statuses as $status) {
            if ($status->severity() > $mostSerious->severity()) {
                $mostSerious = $status;
            }
        }

        return $mostSerious;
    }

    /**
     * The mark of one hour: its range, its worst result and how many runs failed, warned and passed, or that the
     * check did not run.
     *
     * @param  array<string, int>  $statusCounts
     * @return HourMark
     */
    private function mark(CarbonImmutable $hour, HealthCheckStatus $healthCheckStatus, array $statusCounts): array
    {
        $failedRuns = ($statusCounts[HealthCheckStatus::Failed->value] ?? 0) + ($statusCounts[HealthCheckStatus::Crashed->value] ?? 0);
        $warnedRuns = $statusCounts[HealthCheckStatus::Warning->value] ?? 0;
        $healthyRuns = $statusCounts[HealthCheckStatus::Ok->value] ?? 0;
        $details = [];

        if ($failedRuns > 0) {
            $details[] = trans_choice('admin/health.detail.availability.day_failures', $failedRuns, ['count' => $failedRuns]);
        }

        if ($warnedRuns > 0) {
            $details[] = trans_choice('admin/health.detail.availability.day_warnings', $warnedRuns, ['count' => $warnedRuns]);
        }

        if ($healthyRuns > 0) {
            $details[] = trans_choice('admin/health.board.hours.healthy_runs', $healthyRuns, ['count' => $healthyRuns]);
        }

        if ($details === []) {
            $details[] = TranslatedText::of('admin/health.board.hours.no_runs');
        }

        return [
            'date' => $hour->translatedFormat(TranslatedText::of('admin/dashboard.chart_date_formats.day')).', '.$hour->format('H:00').' – '.$hour->addHour()->format('H:00'),
            'result' => ['label' => $healthCheckStatus->label(), 'icon' => $healthCheckStatus->icon(), 'tone' => $healthCheckStatus->tone()],
            'details' => $details,
        ];
    }
}
