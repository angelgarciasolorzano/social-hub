<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use Carbon\CarbonImmutable;

/**
 * The status changes of one health check with the problems that repeat put together: a period with the same status
 * and the same message, its numbers aside, as the problem before it, after less than `MERGE_GAP_SECONDS` of OK
 * runs, joins that problem's entry, which then says how many times it happened, from when to when and how long it
 * lasted in all. Everything comes from `HealthCheckHistory::statusChanges()`; the limit counts the entries after
 * they are put together.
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

    public function __construct(private HealthCheckHistory $healthCheckHistory) {}

    /**
     * The entries of the last days, newest first, up to the limit. The entry of a problem that is still going on has
     * no end, and its duration runs until now.
     *
     * @return list<StatusGroup>
     */
    public function forCheck(string $checkName, int $days, int $limit = 50): array
    {
        $groups = [];
        $pendingOkPeriod = null;

        foreach (array_reverse($this->healthCheckHistory->statusChanges($checkName, $days, PHP_INT_MAX)) as $period) {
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

        return \array_slice(array_reverse($groups), 0, $limit);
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
