<?php

declare(strict_types=1);

use App\Modules\Admin\Data\ReportChartData;
use App\Modules\Admin\Services\ReportChartGeometry;

/**
 * @param  ReportChartData::TYPE_*  $type
 * @param  list<list<float>>  $values
 */
function reportChart(string $type, array $values, ?string $unit = null, string $text = 'Text'): ReportChartData
{
    return new ReportChartData(
        title: "{$text} title",
        type: $type,
        labels: array_map(static fn (int $index): string => "{$text} {$index}", array_keys($values[0] ?? [])),
        series: array_map(static fn (int $index): array => ['name' => "{$text} series {$index}", 'values' => $values[$index]], array_keys($values)),
        unit: $unit,
    );
}

/**
 * The points of the first line, as pairs of coordinates.
 *
 * @param  array{lines: list<array{points: string}>}  $drawing
 * @return non-empty-list<list<float>>
 */
function linePoints(array $drawing): array
{
    return array_map(
        static fn (string $point): array => array_map(floatval(...), explode(',', $point)),
        explode(' ', $drawing['lines'][0]['points']),
    );
}

beforeEach(function (): void {
    app()->setLocale('en');
    $this->reportChartGeometry = resolve(ReportChartGeometry::class);
});

it('keeps every point of a line inside the chart, on a scale that starts at zero', function (ReportChartData $reportChartData): void {
    $drawing = $this->reportChartGeometry->draw($reportChartData);
    $points = linePoints($drawing);

    expect($points)->toHaveSameSize($reportChartData->labels)
        ->and(array_column($points, 0))->each->toBeBetween($drawing['left'], $drawing['right'])
        ->and(array_column($points, 1))->each->toBeBetween($drawing['top'], $drawing['bottom'])
        ->and($drawing['valueTicks'][0]['position'])->toBe($drawing['bottom'])
        ->and($drawing['valueTicks'][0]['label'])->toStartWith('0')
        ->and($drawing['valueTicks'][count($drawing['valueTicks']) - 1]['position'])->toBe($drawing['top']);
})->with([
    'large values' => [fn (): ReportChartData => reportChart(ReportChartData::TYPE_LINE, [[3.0, 123_456.0, 80_000.0]], 'MB')],
    'tiny values' => [fn (): ReportChartData => reportChart(ReportChartData::TYPE_LINE, [[0.0003, 0.0007, 0.0001]], 'GB')],
    'a value on the end of the scale' => [fn (): ReportChartData => reportChart(ReportChartData::TYPE_LINE, [[0.1, 0.3]], 's')],
    'two hundred points' => [fn (): ReportChartData => reportChart(ReportChartData::TYPE_LINE, [array_map(floatval(...), range(1, 200))], 's')],
]);

it('stacks the parts of a bar without leaving the chart', function (): void {
    $drawing = $this->reportChartGeometry->draw(reportChart(ReportChartData::TYPE_BAR, [[4.0, 0.0], [6.0, 2.0]]));
    [$firstPart, $secondPart, $otherBar] = $drawing['bars'];

    expect($drawing['bars'])->toHaveCount(3)
        ->and($firstPart['y'] + $firstPart['height'])->toBe($drawing['bottom'])
        ->and($secondPart['y'])->toBe($drawing['top'])
        ->and($secondPart['y'] + $secondPart['height'])->toBeLessThan($firstPart['y'])
        ->and($firstPart['x'])->toBe($secondPart['x'])
        ->and($firstPart['x'])->toBeGreaterThan($drawing['left'])
        ->and($otherBar['x'] + $otherBar['width'])->toBeLessThan($drawing['right'])
        ->and($firstPart['color'])->not->toBe($secondPart['color']);
});

it('draws a single point, or only zeros, without dividing by zero', function (ReportChartData $reportChartData): void {
    $drawing = $this->reportChartGeometry->draw($reportChartData);

    expect(array_column($drawing['valueTicks'], 'label'))->toContain('0 s')
        ->and(view('admin::reports.chart', ['chart' => $reportChartData, 'drawing' => $drawing])->render())
        ->not->toContain('NAN', 'INF');
})->with([
    'one point in a line' => [fn (): ReportChartData => reportChart(ReportChartData::TYPE_LINE, [[5.0]], 's')],
    'one bar' => [fn (): ReportChartData => reportChart(ReportChartData::TYPE_BAR, [[5.0]], 's')],
    'one zero in a line' => [fn (): ReportChartData => reportChart(ReportChartData::TYPE_LINE, [[0.0]], 's')],
    'a line of zeros' => [fn (): ReportChartData => reportChart(ReportChartData::TYPE_LINE, [[0.0, 0.0, 0.0]], 's')],
    'bars of zero' => [fn (): ReportChartData => reportChart(ReportChartData::TYPE_BAR, [[0.0, 0.0, 0.0]], 's')],
]);

it('never counts in fractions and writes the values in the current language', function (): void {
    $counts = $this->reportChartGeometry->draw(reportChart(ReportChartData::TYPE_BAR, [[1.0, 2.0]]));
    app()->setLocale('es');
    $sizes = $this->reportChartGeometry->draw(reportChart(ReportChartData::TYPE_LINE, [[0.05, 0.09]], 'GB'));

    expect(array_column($counts['valueTicks'], 'label'))->toBe(['0', '1', '2'])
        ->and(array_column($sizes['valueTicks'], 'label'))->toBe(['0 GB', '0,02 GB', '0,04 GB', '0,06 GB', '0,08 GB', '0,1 GB'])
        ->and($sizes['lastValue'])->toBe('0,09 GB');
});

it('shows a few labels of a long period, with the first and the last one', function (): void {
    $labelTicks = $this->reportChartGeometry->draw(reportChart(ReportChartData::TYPE_BAR, [array_fill(0, 90, 1.0)]))['labelTicks'];

    expect($labelTicks)->toHaveCount(7)
        ->and($labelTicks[0]['label'])->toBe('Text 0')
        ->and($labelTicks[6]['label'])->toBe('Text 89');
});

it('has a legend only with several series', function (): void {
    expect($this->reportChartGeometry->draw(reportChart(ReportChartData::TYPE_LINE, [[1.0]]))['legend'])->toBeEmpty()
        ->and(array_column($this->reportChartGeometry->draw(reportChart(ReportChartData::TYPE_LINE, [[1.0], [2.0]]))['legend'], 'name'))
        ->toBe(['Text series 0', 'Text series 1']);
});

it('rejects more series than colors instead of repeating one', function (): void {
    $this->reportChartGeometry->draw(reportChart(ReportChartData::TYPE_LINE, array_fill(0, count(ReportChartGeometry::SERIES_COLORS) + 1, [1.0])));
})->throws(InvalidArgumentException::class);

it('escapes every text of the chart', function (): void {
    $reportChartData = reportChart(ReportChartData::TYPE_LINE, [[1.0], [2.0]], '<b>u</b>', '<script>alert("x")</script>');

    expect(view('admin::reports.chart', ['chart' => $reportChartData, 'drawing' => $this->reportChartGeometry->draw($reportChartData)])->render())
        ->not->toContain('<script', '<b>')
        ->toContain('&lt;script&gt;', '&lt;b&gt;');
});
