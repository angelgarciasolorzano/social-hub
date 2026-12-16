<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Data\ReportChartData;
use InvalidArgumentException;

/**
 * Turns a chart of a report into what its SVG draws: lines, stacked bars, the scale and the labels, in the units of
 * a fixed canvas. Nothing is drawn by a script, so the PDF never waits for one.
 *
 * @phpstan-type ChartBar array{x: float, y: float, width: float, height: float, color: string}
 * @phpstan-type ChartLine array{points: string, color: string, lastX: float, lastY: float}
 * @phpstan-type ChartTick array{position: float, label: string}
 * @phpstan-type ChartLegendEntry array{name: string, color: string}
 * @phpstan-type ChartDrawing array{
 *     width: int,
 *     height: int,
 *     left: float,
 *     right: float,
 *     top: float,
 *     bottom: float,
 *     valueTicks: list<ChartTick>,
 *     labelTicks: list<ChartTick>,
 *     bars: list<ChartBar>,
 *     lines: list<ChartLine>,
 *     lastValue: string|null,
 *     legend: list<ChartLegendEntry>
 * }
 */
final readonly class ReportChartGeometry
{
    /**
     * The color of each series, in order. They stay apart on paper and for color-blind readers, so a chart with
     * more series than colors is rejected instead of repeating one.
     *
     * @var non-empty-list<string>
     */
    public const array SERIES_COLORS = ['#257de0', '#d9541e', '#009a7b'];

    private const int WIDTH = 680;

    private const int HEIGHT = 220;

    private const float TOP = 14.0;

    private const float BOTTOM = 192.0;

    private const float LABELS_GAP = 10.0;

    private const float MINIMUM_SIDE_MARGIN = 36.0;

    /**
     * How wide a character of a label is, on average, at the size the view writes it.
     */
    private const float CHARACTER_WIDTH = 6.2;

    /**
     * The most labels under the chart, so that the ones with a time do not touch.
     */
    private const int LABELS_LIMIT = 7;

    private const int VALUE_STEPS = 5;

    private const float BAR_SHARE = 0.7;

    private const float BAR_MAXIMUM_WIDTH = 24.0;

    /**
     * The space between two stacked parts of a bar.
     */
    private const float STACK_GAP = 1.5;

    public function __construct(private ReportContent $reportContent) {}

    /**
     * @return ChartDrawing
     */
    public function draw(ReportChartData $reportChartData): array
    {
        throw_if(
            \count($reportChartData->series) > \count(self::SERIES_COLORS),
            InvalidArgumentException::class,
            "The chart \"{$reportChartData->title}\" has more series than colors.",
        );

        $isBar = $reportChartData->type === ReportChartData::TYPE_BAR;
        $step = $this->valueStep($this->highestValue($reportChartData), onlyWholeNumbers: $reportChartData->unit === null);
        $highestTick = $this->highestTick($this->highestValue($reportChartData), $step);
        $valueTicks = $this->valueTicks($step, $highestTick, $reportChartData->unit);
        $lastValue = $isBar || \count($reportChartData->series) > 1 ? null : $this->lastValue($reportChartData, $step);
        $left = $this->sideMargin(array_column($valueTicks, 'label'));
        $right = self::WIDTH - $this->sideMargin($lastValue === null ? [] : [$lastValue]);
        $positions = $this->positions(\count($reportChartData->labels), $left, $right, $isBar);

        return [
            'width' => self::WIDTH,
            'height' => self::HEIGHT,
            'left' => $left,
            'right' => $right,
            'top' => self::TOP,
            'bottom' => self::BOTTOM,
            'valueTicks' => $valueTicks,
            'labelTicks' => $this->labelTicks($reportChartData->labels, $positions),
            'bars' => $isBar ? $this->bars($reportChartData, $positions, $right - $left, $highestTick) : [],
            'lines' => $isBar ? [] : $this->lines($reportChartData, $positions, $highestTick),
            'lastValue' => $lastValue,
            'legend' => \count($reportChartData->series) > 1 ? $this->legend($reportChartData) : [],
        ];
    }

    /**
     * The highest value the scale must reach: the tallest stack in a chart of bars, the highest point in one of lines.
     */
    private function highestValue(ReportChartData $reportChartData): float
    {
        $highestValue = 0.0;

        foreach (array_keys($reportChartData->labels) as $index) {
            $values = array_map(static fn (array $series): float => max(0.0, $series['values'][$index]), $reportChartData->series);
            $highestValue = max($highestValue, $reportChartData->type === ReportChartData::TYPE_BAR ? array_sum($values) : max([0.0, ...$values]));
        }

        return $highestValue;
    }

    /**
     * The distance between two values of the scale: 1, 2 or 5 times a power of ten, and never a fraction for counts.
     */
    private function valueStep(float $highestValue, bool $onlyWholeNumbers): float
    {
        if ($highestValue <= 0.0) {
            return 1.0;
        }

        $exactStep = $highestValue / self::VALUE_STEPS;
        $magnitude = 10 ** floor(log10($exactStep));
        $step = $magnitude * match (true) {
            $exactStep <= $magnitude => 1,
            $exactStep <= 2 * $magnitude => 2,
            $exactStep <= 5 * $magnitude => 5,
            default => 10,
        };

        return $onlyWholeNumbers ? max(1.0, $step) : $step;
    }

    /**
     * The end of the scale: the first step at or above the highest value, so that everything fits in the chart.
     */
    private function highestTick(float $highestValue, float $step): float
    {
        return max(1.0, ceil(round($highestValue / $step, 6))) * $step;
    }

    /**
     * @return list<ChartTick>
     */
    private function valueTicks(float $step, float $highestTick, ?string $unit): array
    {
        return array_map(
            fn (int $index): array => [
                'position' => $this->height($index * $step, $highestTick),
                'label' => $this->value($index * $step, $this->decimals($step), $unit),
            ],
            range(0, (int) round($highestTick / $step)),
        );
    }

    /**
     * How many decimals tell one step of the scale from the next.
     */
    private function decimals(float $step): int
    {
        return (int) max(0, -floor(log10($step) + 1e-9));
    }

    private function value(float $value, int $decimals, ?string $unit): string
    {
        $number = $this->reportContent->number($value, $decimals);

        return $unit === null ? $number : "{$number} {$unit}";
    }

    /**
     * The latest value of a line, written next to its end with one decimal more than the scale.
     */
    private function lastValue(ReportChartData $reportChartData, float $step): string
    {
        $values = $reportChartData->series[0]['values'];

        return $this->value($values[\count($values) - 1], $this->decimals($step) + 1, $reportChartData->unit);
    }

    /**
     * The room the longest of the given labels needs beside the chart.
     *
     * @param  list<string>  $labels
     */
    private function sideMargin(array $labels): float
    {
        $longestLabel = max([0, ...array_map(mb_strlen(...), $labels)]);

        return max(self::MINIMUM_SIDE_MARGIN, round(self::LABELS_GAP + $longestLabel * self::CHARACTER_WIDTH, 2));
    }

    /**
     * Where each label falls. A line goes from side to side and a bar has its own slot; a single point is centered.
     *
     * @return list<float>
     */
    private function positions(int $count, float $left, float $right, bool $isBar): array
    {
        $width = $right - $left;

        if ($isBar || $count === 1) {
            return array_map(static fn (int $index): float => round($left + ($index + 0.5) * $width / $count, 2), range(0, $count - 1));
        }

        return array_map(static fn (int $index): float => round($left + $index * $width / ($count - 1), 2), range(0, $count - 1));
    }

    private function height(float $value, float $highestTick): float
    {
        return round(self::BOTTOM - max(0.0, $value) / $highestTick * (self::BOTTOM - self::TOP), 2);
    }

    /**
     * Some of the labels, evenly spread and always with the first and the last one.
     *
     * @param  list<string>  $labels
     * @param  list<float>  $positions
     * @return list<ChartTick>
     */
    private function labelTicks(array $labels, array $positions): array
    {
        $lastIndex = \count($labels) - 1;
        $ticksCount = min(\count($labels), self::LABELS_LIMIT);
        $ticks = [];

        for ($tick = 0; $tick < $ticksCount; $tick++) {
            $index = $ticksCount === 1 ? 0 : (int) round($tick * $lastIndex / ($ticksCount - 1));
            $ticks[] = ['position' => $positions[$index], 'label' => $labels[$index]];
        }

        return $ticks;
    }

    /**
     * The parts of each bar, stacked in the order of the series. A value of zero draws nothing.
     *
     * @param  list<float>  $positions
     * @return list<ChartBar>
     */
    private function bars(ReportChartData $reportChartData, array $positions, float $width, float $highestTick): array
    {
        $barWidth = round(min(self::BAR_MAXIMUM_WIDTH, $width / \count($positions) * self::BAR_SHARE), 2);
        $bars = [];

        foreach ($positions as $index => $position) {
            $stackedValue = 0.0;

            foreach ($reportChartData->series as $seriesIndex => $series) {
                $value = max(0.0, $series['values'][$index]);

                if ($value === 0.0) {
                    continue;
                }

                $top = $this->height($stackedValue + $value, $highestTick);
                $height = $this->height($stackedValue, $highestTick) - $top;
                $gap = $stackedValue > 0.0 && $height > 2 * self::STACK_GAP ? self::STACK_GAP : 0.0;

                $bars[] = [
                    'x' => round($position - $barWidth / 2, 2),
                    'y' => $top,
                    'width' => $barWidth,
                    'height' => round($height - $gap, 2),
                    'color' => self::SERIES_COLORS[$seriesIndex],
                ];
                $stackedValue += $value;
            }
        }

        return $bars;
    }

    /**
     * @param  list<float>  $positions
     * @return list<ChartLine>
     */
    private function lines(ReportChartData $reportChartData, array $positions, float $highestTick): array
    {
        $lines = [];

        foreach ($reportChartData->series as $seriesIndex => $series) {
            $heights = array_map(fn (float $value): float => $this->height($value, $highestTick), $series['values']);

            $lines[] = [
                'points' => implode(' ', array_map(static fn (float $position, float $height): string => "{$position},{$height}", $positions, $heights)),
                'color' => self::SERIES_COLORS[$seriesIndex],
                'lastX' => $positions[\count($positions) - 1],
                'lastY' => $heights[\count($heights) - 1],
            ];
        }

        return $lines;
    }

    /**
     * @return list<ChartLegendEntry>
     */
    private function legend(ReportChartData $reportChartData): array
    {
        $legend = [];

        foreach ($reportChartData->series as $seriesIndex => $series) {
            $legend[] = ['name' => $series['name'], 'color' => self::SERIES_COLORS[$seriesIndex]];
        }

        return $legend;
    }
}
