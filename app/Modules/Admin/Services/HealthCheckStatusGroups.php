<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use Carbon\CarbonImmutable;

/**
 * The status changes of one health check with the problems that repeat put together: a period with the same status
 * and the same message, its numbers aside, as the problem before it, after less than `MERGE_GAP_SECONDS` of OK
 * runs, joins that problem's entry, which then says how many times it happened, from when to when and how long it
 * lasted in all. Everything comes from `HealthCheckHistory::statusChanges()`; the limit counts the entries after
 * they are put together. `summary()` reads the same changes, without the limit, and `forCheckWithSummary()` gives
 * both from a single read.
 *
 * @phpstan-import-type StatusPeriod from HealthCheckHistory
 *
 * @phpstan-type StatusGroup array{
 *     status: string,
 *     message: string|null,
 *     startedAt: CarbonImmutable,
 *     lastStartedAt: CarbonImmutable,
 *     endedAt: CarbonImmutable|null,
 *     occurrences: int,
 *     durationSeconds: int,
 * }
 * @phpstan-type StatusSummary array{
 *     secondsByStatus: array<string, int>,
 *     longestOutage: array{startedAt: CarbonImmutable, durationSeconds: int}|null,
 * }
 */
final readonly class HealthCheckStatusGroups
{
    /**
     * The longest stretch of OK runs, in seconds, that still joins two equal problems.
     */
    public const int MERGE_GAP_SECONDS = 3600;

    /**
     * The stored status of a run that was OK, as `Spatie\Health\Enums\Status::ok()` writes it.
     */
    private const string STATUS_OK = 'ok';

    /**
     * The stored statuses of a run that was down, as `Spatie\Health\Enums\Status` writes them.
     */
    private const array OUTAGE_STATUSES = ['failed', 'crashed'];

    public function __construct(private HealthCheckHistory $healthCheckHistory) {}

    /**
     * The entries of the last days, newest first, up to the limit. The entry of a problem that is still going on has
     * no end, and its duration runs until now.
     *
     * @return list<StatusGroup>
     */
    public function forCheck(string $checkName, int $days, int $limit = 50): array
    {
        return \array_slice(array_reverse($this->grouped($this->periodsOldestFirst($checkName, $days))), 0, $limit);
    }

    /**
     * The entries of `forCheck()` and the summary of `summary()` from a single read of the history.
     *
     * @return array{groups: list<StatusGroup>, summary: StatusSummary}
     */
    public function forCheckWithSummary(string $checkName, int $days, int $limit = 50): array
    {
        $periods = $this->periodsOldestFirst($checkName, $days);
        $groups = $this->grouped($periods);

        return [
            'groups' => \array_slice(array_reverse($groups), 0, $limit),
            'summary' => $this->summaryOf($periods, $groups),
        ];
    }

    /**
     * How long the check spent in each status during the last days, from its first run in them until now, and its
     * longest outage: the failed or crashed entry that lasted the most, repeats put together. Empty without runs.
     *
     * @return StatusSummary
     */
    public function summary(string $checkName, int $days): array
    {
        $periods = $this->periodsOldestFirst($checkName, $days);

        return $this->summaryOf($periods, $this->grouped($periods));
    }

    /**
     * @param  list<StatusPeriod>  $periods
     * @param  list<StatusGroup>  $groups
     * @return StatusSummary
     */
    private function summaryOf(array $periods, array $groups): array
    {
        $secondsByStatus = [];

        foreach ($periods as $period) {
            $secondsByStatus[$period['status']] = ($secondsByStatus[$period['status']] ?? 0) + $this->durationSeconds($period);
        }

        $longestOutage = null;

        foreach ($groups as $group) {
            if (\in_array($group['status'], self::OUTAGE_STATUSES, true)
                && ($longestOutage === null || $group['durationSeconds'] > $longestOutage['durationSeconds'])) {
                $longestOutage = ['startedAt' => $group['startedAt'], 'durationSeconds' => $group['durationSeconds']];
            }
        }

        return ['secondsByStatus' => $secondsByStatus, 'longestOutage' => $longestOutage];
    }

    /**
     * @return list<StatusPeriod>
     */
    private function periodsOldestFirst(string $checkName, int $days): array
    {
        return array_reverse($this->healthCheckHistory->statusChanges($checkName, $days, PHP_INT_MAX));
    }

    /**
     * The periods, oldest first, put together into entries, oldest first.
     *
     * @param  list<StatusPeriod>  $periods
     * @return list<StatusGroup>
     */
    private function grouped(array $periods): array
    {
        $groups = [];
        $pendingOkPeriod = null;

        foreach ($periods as $period) {
            if ($period['status'] === self::STATUS_OK) {
                if ($pendingOkPeriod !== null) {
                    $groups[] = $this->newGroup($pendingOkPeriod);
                }

                $pendingOkPeriod = $period;

                continue;
            }

            $lastIndex = array_key_last($groups);

            if ($lastIndex !== null && $this->joins($groups[$lastIndex], $pendingOkPeriod, $period)) {
                $groups[$lastIndex] = $this->joined($groups[$lastIndex], $period);
                $pendingOkPeriod = null;

                continue;
            }

            if ($pendingOkPeriod !== null) {
                $groups[] = $this->newGroup($pendingOkPeriod);
                $pendingOkPeriod = null;
            }

            $groups[] = $this->newGroup($period);
        }

        if ($pendingOkPeriod !== null) {
            $groups[] = $this->newGroup($pendingOkPeriod);
        }

        return $groups;
    }

    /**
     * Whether the period repeats the problem of the group after nothing but a short stretch of OK runs.
     *
     * @param  StatusGroup  $group
     * @param  StatusPeriod|null  $okPeriod
     * @param  StatusPeriod  $period
     */
    private function joins(array $group, ?array $okPeriod, array $period): bool
    {
        return $okPeriod !== null
            && $group['status'] === $period['status']
            && $this->withoutNumbers($group['message']) === $this->withoutNumbers($period['message'])
            && $okPeriod['startedAt']->diffInSeconds($period['startedAt']) < self::MERGE_GAP_SECONDS;
    }

    /**
     * The group with one more time of its problem; its message becomes the newest one.
     *
     * @param  StatusGroup  $group
     * @param  StatusPeriod  $period
     * @return StatusGroup
     */
    private function joined(array $group, array $period): array
    {
        return [
            ...$group,
            'message' => $period['message'],
            'lastStartedAt' => $period['startedAt'],
            'endedAt' => $period['endedAt'],
            'occurrences' => $group['occurrences'] + 1,
            'durationSeconds' => $group['durationSeconds'] + $this->durationSeconds($period),
        ];
    }

    /**
     * @param  StatusPeriod  $period
     * @return StatusGroup
     */
    private function newGroup(array $period): array
    {
        return [
            'status' => $period['status'],
            'message' => $period['message'],
            'startedAt' => $period['startedAt'],
            'lastStartedAt' => $period['startedAt'],
            'endedAt' => $period['endedAt'],
            'occurrences' => 1,
            'durationSeconds' => $this->durationSeconds($period),
        ];
    }

    /**
     * @param  StatusPeriod  $period
     */
    private function durationSeconds(array $period): int
    {
        return (int) $period['startedAt']->diffInSeconds($period['endedAt'] ?? CarbonImmutable::now());
    }

    /**
     * The message with every number replaced, so the same problem with other figures compares as equal.
     */
    private function withoutNumbers(?string $message): ?string
    {
        return $message === null ? null : preg_replace('/\d+(?:[.,]\d+)*/', '#', $message);
    }
}
