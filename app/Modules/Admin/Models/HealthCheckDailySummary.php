<?php

declare(strict_types=1);

namespace App\Modules\Admin\Models;

use App\Modules\Admin\Database\Factories\HealthCheckDailySummaryFactory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * What the runs of one health check looked like on one day: how many ended in each status and, for each of the
 * check's measurements (`HealthCheckMeasurements`), its lowest, highest and last value. `health:summarize-daily`
 * writes one row per check and day from the health check history, which keeps 7 days; the rows are kept for
 * `RETENTION_DAYS` and pruned with the rest of the monitoring history.
 *
 * @property int $id
 * @property string $check_name
 * @property CarbonImmutable $date
 * @property array<string, int> $status_counts
 * @property array<string, array{min: float|int, max: float|int, last: float|int}> $measurements
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 *
 * @mixin IdeHelperHealthCheckDailySummary
 */
#[UseFactory(HealthCheckDailySummaryFactory::class)]
#[Fillable([
    'check_name',
    'date',
    'status_counts',
    'measurements',
])]
class HealthCheckDailySummary extends Model
{
    /** @use HasFactory<HealthCheckDailySummaryFactory> */
    use HasFactory;

    use MassPrunable;

    /**
     * How many days of summaries are kept.
     */
    public const int RETENTION_DAYS = 365;

    /**
     * The summaries of days older than the retention.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where('date', '<', CarbonImmutable::today()->subDays(self::RETENTION_DAYS)->toDateString());
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'date' => 'immutable_date',
            'status_counts' => 'array',
            'measurements' => 'array',
        ];
    }
}
