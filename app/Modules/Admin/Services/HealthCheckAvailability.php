<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Models\HealthCheckDailySummary;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Spatie\Health\Models\HealthCheckResultHistoryItem;
use stdClass;

/**
 * How often each health check was OK between two days, for periods longer than the 7 days the health check history
 * keeps. Each day is counted once per check: from its daily summary when it has one, and from the history
 * otherwise. Today always comes from the history, because a summary of it would be incomplete.
 *
 * Like `HealthCheckHistory::uptimePercentage()`, skipped runs do not count.
 *
 * @phpstan-type DailyStatusCounts array<string, array<string, array<string, int>>>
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
        $countsByCheck = $this->historyCounts($firstDay, $lastDay);

        foreach ($this->summaryCounts($firstDay, $lastDay) as $checkName => $countsByDay) {
            $countsByCheck[$checkName] = array_replace($countsByCheck[$checkName] ?? [], $countsByDay);
        }

        $percentages = [];

        foreach ($countsByCheck as $checkName => $countsByDay) {
            $runs = 0;
            $okRuns = 0;

            foreach ($countsByDay as $counts) {
                $runs += array_sum($counts) - ($counts[self::STATUS_SKIPPED] ?? 0);
                $okRuns += $counts[self::STATUS_OK] ?? 0;
            }

            if ($runs > 0) {
                $percentages[$checkName] = round($okRuns / $runs * 100, 1);
            }
        }

        return $percentages;
    }

    /**
     * The runs of each check per day and status in the daily summaries, without today's.
     *
     * @return DailyStatusCounts
     */
    private function summaryCounts(CarbonImmutable $firstDay, CarbonImmutable $lastDay): array
    {
        $counts = [];

        $summaries = HealthCheckDailySummary::query()
            ->whereBetween('date', [$firstDay->toDateString(), $lastDay->toDateString()])
            ->where('date', '<', CarbonImmutable::today()->toDateString())
            ->get(['id', 'check_name', 'date', 'status_counts']);

        foreach ($summaries as $summary) {
            $counts[$summary->check_name][$summary->date->toDateString()] = $summary->status_counts;
        }

        return $counts;
    }

    /**
     * The runs of each check per day and status in the health check history.
     *
     * @return DailyStatusCounts
     */
    private function historyCounts(CarbonImmutable $firstDay, CarbonImmutable $lastDay): array
    {
        $counts = [];

        /** @var Collection<int, object{check_name: string, day: string, status: string, runs: int|string}&stdClass> $rows */
        $rows = HealthCheckResultHistoryItem::query()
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
