<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Models\HealthCheckDailySummary;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Spatie\Health\Models\HealthCheckResultHistoryItem;
use stdClass;

/**
 * How often each health check was OK between two days, in all or day by day, for periods longer than the 7 days the health check history
 * keeps. Each day is counted once per check: from its daily summary when it has one, and from the history
 * otherwise. Today always comes from the history, because a summary of it would be incomplete.
 *
 * Like `HealthCheckHistory::uptimePercentage()`, skipped runs do not count.
 *
 * @phpstan-type DailyStatusCounts array<string, array<string, array<string, int>>>
 * @phpstan-type AvailabilityDay array{date: CarbonImmutable, percentage: float|null, statusCounts: array<string, int>}
 */
final readonly class HealthCheckAvailability
{
    /**
     * The stored status of a run that was OK, as `Spatie\Health\Enums\Status::ok()` writes it.
     */
    private const string STATUS_OK = 'ok';

    /**
     * The stored status of a skipped run, as `Spatie\Health\Enums\Status::skipped()` writes it.
     */
    private const string STATUS_SKIPPED = 'skipped';

    /**
     * The share of the check's runs that were OK between the two days, both included, from 0 to 100 with one
     * decimal. Null when no run counts.
     */
    public function percentage(string $checkName, CarbonImmutable $firstDay, CarbonImmutable $lastDay): ?float
    {
        return $this->percentages($firstDay, $lastDay)[$checkName] ?? null;
    }

    /**
     * The same share for every check with runs that count, keyed by check name. A check without them is left out.
     *
     * @return array<string, float>
     */
    public function percentages(CarbonImmutable $firstDay, CarbonImmutable $lastDay): array
    {
        $percentages = [];

        foreach ($this->dailyCounts($firstDay, $lastDay) as $checkName => $countsByDay) {
            $percentage = $this->percentageOf(...array_values($countsByDay));

            if ($percentage !== null) {
                $percentages[$checkName] = $percentage;
            }
        }

        return $percentages;
    }

    /**
     * Every day between the two, both included and the oldest first, with the check's runs in each status and the
     * share of them that were OK. A day without runs that count has no percentage, rather than 0.
     *
     * @return list<AvailabilityDay>
     */
    public function days(string $checkName, CarbonImmutable $firstDay, CarbonImmutable $lastDay): array
    {
        $countsByDay = $this->dailyCounts($firstDay, $lastDay, $checkName)[$checkName] ?? [];
        $days = [];

        for ($day = $firstDay->startOfDay(); $day->lte($lastDay); $day = $day->addDay()) {
            $statusCounts = $countsByDay[$day->toDateString()] ?? [];
            $days[] = ['date' => $day, 'percentage' => $this->percentageOf($statusCounts), 'statusCounts' => $statusCounts];
        }

        return $days;
    }

    /**
     * The runs of each check per day and status: from the daily summary of a day when it has one, and from the history
     * otherwise, so no day counts twice. Only the given check's when one is given.
     *
     * @return DailyStatusCounts
     */
    private function dailyCounts(CarbonImmutable $firstDay, CarbonImmutable $lastDay, ?string $checkName = null): array
    {
        $countsByCheck = $this->historyCounts($firstDay, $lastDay, $checkName);

        foreach ($this->summaryCounts($firstDay, $lastDay, $checkName) as $summarizedCheckName => $countsByDay) {
            $countsByCheck[$summarizedCheckName] = array_replace($countsByCheck[$summarizedCheckName] ?? [], $countsByDay);
        }

        return $countsByCheck;
    }

    /**
     * The share of OK runs in the given counts of runs per status, from 0 to 100 with one decimal, or null when no
     * run counts.
     *
     * @param  array<string, int>  ...$statusCounts
     */
    private function percentageOf(array ...$statusCounts): ?float
    {
        $runs = 0;
        $okRuns = 0;

        foreach ($statusCounts as $statusCount) {
            $runs += array_sum($statusCount) - ($statusCount[self::STATUS_SKIPPED] ?? 0);
            $okRuns += $statusCount[self::STATUS_OK] ?? 0;
        }

        return $runs > 0 ? round($okRuns / $runs * 100, 1) : null;
    }

    /**
     * The runs of each check (or only the given one) per day and status in the daily summaries, without today's.
     *
     * @return DailyStatusCounts
     */
    private function summaryCounts(CarbonImmutable $firstDay, CarbonImmutable $lastDay, ?string $checkName): array
    {
        $counts = [];

        $summaries = HealthCheckDailySummary::query()
            ->when($checkName !== null, static fn (Builder $builder): Builder => $builder->where('check_name', $checkName))
            ->whereBetween('date', [$firstDay->toDateString(), $lastDay->toDateString()])
            ->where('date', '<', CarbonImmutable::today()->toDateString())
            ->get(['id', 'check_name', 'date', 'status_counts']);

        foreach ($summaries as $summary) {
            $counts[$summary->check_name][$summary->date->toDateString()] = $summary->status_counts;
        }

        return $counts;
    }

    /**
     * The runs of each check (or only the given one) per day and status in the health check history.
     *
     * @return DailyStatusCounts
     */
    private function historyCounts(CarbonImmutable $firstDay, CarbonImmutable $lastDay, ?string $checkName): array
    {
        $counts = [];

        /** @var Collection<int, object{check_name: string, day: string, status: string, runs: int|string}&stdClass> $rows */
        $rows = HealthCheckResultHistoryItem::query()
            ->when($checkName !== null, static fn (Builder $builder): Builder => $builder->where('check_name', $checkName))
            ->where('created_at', '>=', $firstDay->startOfDay())
            ->where('created_at', '<', $lastDay->addDay()->startOfDay())
            ->toBase()
            ->selectRaw('check_name, DATE(created_at) as day, status, COUNT(*) as runs')
            ->groupByRaw('check_name, DATE(created_at), status')
            ->get();

        foreach ($rows as $row) {
            $counts[$row->check_name][$row->day][$row->status] = (int) $row->runs;
        }

        return $counts;
    }
}
