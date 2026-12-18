<?php

declare(strict_types=1);

use App\Modules\Admin\Data\ReportChartData;
use App\Modules\Admin\Data\ReportDocumentData;
use App\Modules\Admin\Data\ReportSectionData;

/**
 * @param  list<string>  $labels
 * @param  list<array{name: string, values: list<float>}>  $series
 */
function runsChart(array $labels, array $series): ReportChartData
{
    return new ReportChartData('Runs per day', ReportChartData::TYPE_BAR, $labels, $series);
}

it('keeps the sections of a document with their facts, charts and tables', function (): void {
    $reportChartData = runsChart(['Dec 14', 'Dec 15'], [
        ['name' => 'Finished', 'values' => [24.0, 23.0]],
        ['name' => 'Failures', 'values' => [0.0, 1.0]],
    ]);

    $reportDocumentData = new ReportDocumentData(
        title: 'Scheduled task: Database backup',
        subtitle: null,
        period: 'From Dec 14, 2026 to Dec 15, 2026',
        generatedAt: 'Generated on Dec 16, 2026 08:00',
        generatedBy: null,
        sections: [
            new ReportSectionData(
                title: 'Runs',
                facts: [['label' => 'Failures', 'value' => '1']],
                charts: [$reportChartData],
                tables: [['headings' => ['Date', 'Result'], 'rows' => [['Dec 15', 'Failed'], ['Dec 14', 'Finished']]]],
            ),
            new ReportSectionData('Incidents', paragraphs: ['There is no data for this period.']),
        ],
    );

    [$runsSection, $incidentsSection] = $reportDocumentData->sections;

    expect($runsSection->facts)->toBe([['label' => 'Failures', 'value' => '1']])
        ->and($runsSection->charts)->toBe([$reportChartData])
        ->and($runsSection->tables[0]['rows'])->toBe([['Dec 15', 'Failed'], ['Dec 14', 'Finished']])
        ->and($incidentsSection->paragraphs)->toBe(['There is no data for this period.'])
        ->and([...$incidentsSection->facts, ...$incidentsSection->charts, ...$incidentsSection->tables])->toBeEmpty();
});

it('rejects a series without one value per label', function (array $values): void {
    /** @var list<float> $values */
    expect(static fn (): ReportChartData => runsChart(['Dec 14', 'Dec 15'], [
        ['name' => 'Finished', 'values' => [24.0, 23.0]],
        ['name' => 'Failures', 'values' => $values],
    ]))->toThrow(InvalidArgumentException::class, 'The series "Failures" of the chart "Runs per day" must have one value per label.');
})->with([
    'fewer values' => [[1.0]],
    'more values' => [[1.0, 2.0, 3.0]],
]);

it('rejects a chart without labels or series', function (): void {
    expect(static fn (): ReportChartData => runsChart([], [['name' => 'Finished', 'values' => []]]))
        ->toThrow(InvalidArgumentException::class, 'has no data')
        ->and(static fn (): ReportChartData => runsChart(['Dec 14'], []))
        ->toThrow(InvalidArgumentException::class, 'has no data');
});

it('rejects a table row without one cell per heading', function (): void {
    expect(static fn (): ReportSectionData => new ReportSectionData('Runs', tables: [
        ['headings' => ['Date', 'Result'], 'rows' => [['Dec 14', 'Finished'], ['Dec 15']]],
    ]))->toThrow(InvalidArgumentException::class, 'Every row of a table in the section "Runs" must have one cell per heading.');
});
