<?php

declare(strict_types=1);

namespace App\Modules\Admin\Console\Commands;

use App\Modules\Admin\Models\HealthCheckDailySummary;
use App\Modules\Admin\Services\HealthCheckMeasurements;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Spatie\Health\Models\HealthCheckResultHistoryItem;

/**
 * Summarize one day of the health check history into `HealthCheckDailySummary`: per check, how many runs ended
 * in each status and the lowest, highest and last value of each of its measurements. The history keeps 7 days,
 * so the summaries are what the growth trends of a check's detail page read for longer periods. Running it again
 * for the same day replaces that day's summaries.
 */
#[Description('Summarizes one day of the health check history (yesterday by default) for the growth trends.')]
#[Signature('health:summarize-daily {--date= : The day to summarize, as YYYY-MM-DD}')]
class SummarizeHealthChecksCommand extends Command
{
    private const int CHUNK_SIZE = 1000;

    public function handle(HealthCheckMeasurements $healthCheckMeasurements): int
    {
        $day = $this->day();

        if (! $day instanceof CarbonImmutable) {
            $this->error('The --date option must be a day written as YYYY-MM-DD.');

            return self::FAILURE;
        }

        /** @var array<string, array{status_counts: array<string, int>, measurements: array<string, array{min: float, max: float, last: float}>}> $summaries */
        $summaries = [];

        $lazyCollection = HealthCheckResultHistoryItem::query()
            ->where('created_at', '>=', $day->startOfDay())
            ->where('created_at', '<', $day->addDay()->startOfDay())
            ->oldest()
            ->orderBy('id')
            ->lazy(self::CHUNK_SIZE);

        foreach ($lazyCollection as $historyItem) {
            $checkName = $historyItem->check_name;
            $summaries[$checkName] ??= ['status_counts' => [], 'measurements' => []];
            $summaries[$checkName]['status_counts'][$historyItem->status] = ($summaries[$checkName]['status_counts'][$historyItem->status] ?? 0) + 1;

            foreach ($healthCheckMeasurements->forResult($checkName, $historyItem->meta) as $healthCheckMeasurementData) {
                $previous = $summaries[$checkName]['measurements'][$healthCheckMeasurementData->key] ?? null;

                $summaries[$checkName]['measurements'][$healthCheckMeasurementData->key] = [
                    'min' => min($previous['min'] ?? $healthCheckMeasurementData->value, $healthCheckMeasurementData->value),
                    'max' => max($previous['max'] ?? $healthCheckMeasurementData->value, $healthCheckMeasurementData->value),
                    'last' => $healthCheckMeasurementData->value,
                ];
            }
        }

        foreach ($summaries as $checkName => $summary) {
            HealthCheckDailySummary::query()->updateOrCreate(
                ['check_name' => $checkName, 'date' => $day->toDateString()],
                $summary,
            );
        }

        $this->info(\sprintf('Summarized %d health checks for %s.', \count($summaries), $day->toDateString()));

        return self::SUCCESS;
    }

    /**
     * The day to summarize: the `--date` option, or yesterday in the application's timezone. Null when the option
     * is not a valid day.
     */
    private function day(): ?CarbonImmutable
    {
        $date = $this->option('date');

        if (! \is_string($date) || $date === '') {
            return CarbonImmutable::yesterday();
        }

        try {
            $day = CarbonImmutable::createFromFormat('!Y-m-d', $date);
        } catch (InvalidFormatException) {
            return null;
        }

        return $day instanceof CarbonImmutable && $day->toDateString() === $date ? $day : null;
    }
}
