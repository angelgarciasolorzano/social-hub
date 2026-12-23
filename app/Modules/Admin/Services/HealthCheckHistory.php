<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Health\Models\HealthCheckResultHistoryItem;

/**
 * Reads the stored runs of one health check from the health check history (7 days): its latest run, since when
 * it has had its current status, how often it was OK, when its status changed and its results hour by hour.
 * Nothing runs the check again.
 * A check's runs are matched by its exact name, like the Health page's history, even where the column's
 * collation ignores case.
 *
 * @phpstan-type StatusPeriod array{status: string, startedAt: CarbonImmutable, endedAt: CarbonImmutable|null, message: string|null}
 */
final readonly class HealthCheckHistory
{
    /**
     * How a column is compared byte by byte, per database driver.
     *
     * @var array<string, string>
     */
    private const array EXACT_NAME_PREDICATES = [
        'mysql' => 'check_name = CAST(? AS BINARY)',
        'mariadb' => 'check_name = CAST(? AS BINARY)',
        'sqlite' => 'check_name = ? COLLATE BINARY',
        'pgsql' => 'CAST(check_name AS text) COLLATE "C" = ?',
    ];

    private const int CHUNK_SIZE = 1000;

    /**
     * The stored status of a run that was OK, as `Spatie\Health\Enums\Status::ok()` writes it.
     */
    private const string STATUS_OK = 'ok';

    /**
     * The stored status of a skipped run, as `Spatie\Health\Enums\Status::skipped()` writes it.
     */
    private const string STATUS_SKIPPED = 'skipped';

    /**
     * The check's latest stored run, or null when it has none.
     */
    public function latest(string $checkName): ?HealthCheckResultHistoryItem
    {
        return $this->runsOf($checkName)->latest('created_at')->orderByDesc('id')->first();
    }

    /**
     * When the check's current status started: the first run of its latest streak of runs with that status, or
     * null when it has no run.
     */
    public function statusSince(string $checkName): ?CarbonImmutable
    {
        $latest = $this->latest($checkName);

        if (! $latest instanceof HealthCheckResultHistoryItem) {
            return null;
        }

        return $this->streakSince($checkName, [$latest->status]);
    }

    /**
     * When the check's latest streak of runs with any of the given statuses started, or null when its latest run
     * has another status or it has no run.
     *
     * @param  list<string>  $statuses
     */
    public function streakSince(string $checkName, array $statuses): ?CarbonImmutable
    {
        $lastOtherStatus = $this->runsOf($checkName)
            ->whereNotIn('status', $statuses)
            ->latest('created_at')
            ->orderByDesc('id')
            ->first();

        $firstOfStreak = $this->runsOf($checkName)
            ->when(
                $lastOtherStatus instanceof HealthCheckResultHistoryItem,
                static fn (Builder $builder): Builder => $builder->where('created_at', '>', $lastOtherStatus?->created_at),
            )
            ->oldest('created_at')
            ->orderBy('id')
            ->first();

        return $firstOfStreak instanceof HealthCheckResultHistoryItem
            ? CarbonImmutable::instance($firstOfStreak->created_at)
            : null;
    }

    /**
     * The share of the check's runs in the last hours that were OK, from 0 to 100 with one decimal. Skipped runs do
     * not count; null when no run counts.
     */
    public function uptimePercentage(string $checkName, int $hours): ?float
    {
        $runsByStatus = $this->runCounts($checkName, $hours);
        $runs = array_sum($runsByStatus);

        if ($runs === 0) {
            return null;
        }

        return round(($runsByStatus[self::STATUS_OK] ?? 0) / $runs * 100, 1);
    }

    /**
     * How many of the check's runs in the last hours ended in each status, keyed by the stored status. Skipped runs
     * are left out.
     *
     * @return array<string, int>
     */
    public function runCounts(string $checkName, int $hours): array
    {
        /** @var array<string, int|string> $runsByStatus */
        $runsByStatus = $this->runsOf($checkName)
            ->where('created_at', '>=', CarbonImmutable::now()->subHours($hours))
            ->where('status', '!=', self::STATUS_SKIPPED)
            ->toBase()
            ->selectRaw('status, COUNT(*) as runs')
            ->groupBy('status')
            ->pluck('runs', 'status')
            ->all();

        return array_map(intval(...), $runsByStatus);
    }

    /**
     * The periods the check spent in each status during the last days, newest first: each with its status, when it
     * started and ended (null for the current one) and the message of its first run.
     *
     * @return list<StatusPeriod>
     */
    public function statusChanges(string $checkName, int $days, int $limit = 50): array
    {
        /** @var list<StatusPeriod> $periods */
        $periods = [];

        $lazyCollection = $this->runsOf($checkName)
            ->where('created_at', '>=', CarbonImmutable::now()->subDays($days))
            ->oldest('created_at')
            ->orderBy('id')
            ->select(['id', 'status', 'notification_message', 'created_at'])
            ->lazy(self::CHUNK_SIZE);

        foreach ($lazyCollection as $historyItem) {
            $lastIndex = array_key_last($periods);

            if ($lastIndex !== null && $periods[$lastIndex]['status'] === $historyItem->status) {
                continue;
            }

            $startedAt = CarbonImmutable::instance($historyItem->created_at);

            if ($lastIndex !== null) {
                $periods[$lastIndex]['endedAt'] = $startedAt;
            }

            $periods[] = [
                'status' => $historyItem->status,
                'startedAt' => $startedAt,
                'endedAt' => null,
                'message' => $historyItem->notification_message === '' ? null : $historyItem->notification_message,
            ];
        }

        return \array_slice(array_reverse($periods), 0, $limit);
    }

    /**
     * How many of the check's runs between the two moments, both included, ended in each status, by the hour they ran
     * in (`Y-m-d H:00` in the application time), oldest hour first. An hour without runs is left out.
     *
     * @return array<string, array<string, int>>
     */
    public function statusCountsByHour(string $checkName, CarbonImmutable $from, CarbonImmutable $until): array
    {
        $countsByHour = [];

        $lazyCollection = $this->runsOf($checkName)
            ->whereBetween('created_at', [$from, $until])
            ->oldest('created_at')
            ->orderBy('id')
            ->select(['id', 'status', 'created_at'])
            ->lazy(self::CHUNK_SIZE);

        foreach ($lazyCollection as $historyItem) {
            $hour = CarbonImmutable::instance($historyItem->created_at)->format('Y-m-d H:00');
            $countsByHour[$hour][$historyItem->status] = ($countsByHour[$hour][$historyItem->status] ?? 0) + 1;
        }

        return $countsByHour;
    }

    /**
     * @return Builder<HealthCheckResultHistoryItem>
     */
    private function runsOf(string $checkName): Builder
    {
        $builder = HealthCheckResultHistoryItem::query()->where('check_name', $checkName);
        $exactNamePredicate = self::EXACT_NAME_PREDICATES[$builder->getModel()->getConnection()->getDriverName()] ?? null;

        return $exactNamePredicate === null ? $builder : $builder->whereRaw($exactNamePredicate, [$checkName]);
    }
}
