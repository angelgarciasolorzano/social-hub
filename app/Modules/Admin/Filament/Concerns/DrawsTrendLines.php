<?php

declare(strict_types=1);

namespace App\Modules\Admin\Filament\Concerns;

/**
 * Draws the small trend lines of the dashboard blocks as SVG polylines: the points of a line through daily counts,
 * scaled to a fixed drawing area, and that area's view box.
 */
trait DrawsTrendLines
{
    /**
     * The width and the height of the trend line's drawing area.
     */
    private const int TREND_WIDTH = 100;

    private const int TREND_HEIGHT = 32;

    /**
     * The points of a trend line through the given daily counts, oldest on the left, scaled to the drawing area.
     * Counts that are all zero draw a flat line along the bottom.
     *
     * @param  list<float>  $dailyCounts
     */
    public static function trendPoints(array $dailyCounts): string
    {
        $lastIndex = max(\count($dailyCounts) - 1, 1);
        $highestCount = max([...$dailyCounts, 0.0]);
        $drawableHeight = self::TREND_HEIGHT - 2;

        return implode(' ', array_map(
            static function (int $index, float $count) use ($lastIndex, $highestCount, $drawableHeight): string {
                $x = $index / $lastIndex * self::TREND_WIDTH;
                $y = self::TREND_HEIGHT - 1 - ($highestCount > 0 ? $count / $highestCount * $drawableHeight : 0);

                return round($x, 2).','.round($y, 2);
            },
            array_keys($dailyCounts),
            $dailyCounts,
        ));
    }

    /**
     * The view box of the trend line's drawing area, for the SVG that holds the line.
     */
    public function getTrendViewBox(): string
    {
        return '0 0 '.self::TREND_WIDTH.' '.self::TREND_HEIGHT;
    }
}
