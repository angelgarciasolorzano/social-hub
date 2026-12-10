<?php

declare(strict_types=1);

namespace App\Modules\Admin\Listeners;

use Illuminate\Foundation\Events\DiagnosingHealth;
use RuntimeException;
use Spatie\Health\ResultStores\ResultStore;
use Spatie\Health\ResultStores\StoredCheckResults\StoredCheckResult;

/**
 * Make `/up` answer 500 when the last stored run of the health checks has a failed or crashed check.
 * It reads the stored results instead of running the checks, so `/up` stays cheap; warnings and an
 * empty history (a fresh install) leave the route healthy.
 */
class FailHealthRouteOnFailingChecks
{
    /**
     * The `Spatie\Health\Enums\Status` values that make `/up` fail. They are written as strings because
     * that class is not a native enum, and Rector would rewrite its method calls into constants it lacks.
     *
     * @var list<string>
     */
    private const array FAILING_STATUSES = ['failed', 'crashed'];

    public function __construct(private readonly ResultStore $resultStore) {}

    public function handle(DiagnosingHealth $diagnosingHealth): void
    {
        $failingCheckNames = $this->resultStore->latestResults()?->storedCheckResults
            ->filter(static fn (StoredCheckResult $storedCheckResult): bool => \in_array(
                $storedCheckResult->status,
                self::FAILING_STATUSES,
                true,
            ))
            ->map(static fn (StoredCheckResult $storedCheckResult): string => $storedCheckResult->name)
            ->values()
            ->all() ?? [];

        if ($failingCheckNames === []) {
            return;
        }

        throw new RuntimeException('Failing health checks: '.implode(', ', $failingCheckNames).'.');
    }
}
