<?php

declare(strict_types=1);

namespace App\Modules\Admin\Data;

use InvalidArgumentException;
use Spatie\LaravelData\Data;

/**
 * One chart of a report: each series has one value per label, in the same order. `unit` goes next to the values
 * ("s", "GB"), and is null when they are plain counts. A section without data has no chart, so an empty one is
 * rejected. A `muted` series is drawn in gray: it counts something that did not happen.
 *
 * @phpstan-type ReportChartSeries array{name: string, values: list<float>, muted?: bool}
 */
final class ReportChartData extends Data
{
    public const string TYPE_LINE = 'line';

    public const string TYPE_BAR = 'bar';

    /**
     * @param  self::TYPE_*  $type
     * @param  list<string>  $labels
     * @param  list<ReportChartSeries>  $series
     */
    public function __construct(
        public string $title,
        public string $type,
        public array $labels,
        public array $series,
        public ?string $unit = null,
    ) {
        throw_if($labels === [] || $series === [], InvalidArgumentException::class, "The chart \"{$title}\" has no data.");

        foreach ($series as $chartSeries) {
            throw_if(
                \count($chartSeries['values']) !== \count($labels),
                InvalidArgumentException::class,
                "The series \"{$chartSeries['name']}\" of the chart \"{$title}\" must have one value per label.",
            );
        }
    }
}
