<?php

declare(strict_types=1);

namespace App\Modules\Admin\Data;

use InvalidArgumentException;
use Spatie\LaravelData\Data;

/**
 * One section of a report. Its parts are shown in this order, and the ones without content are left out: the
 * paragraphs, the facts (a name and its value), the charts and the tables. A section without data says so in a
 * paragraph.
 *
 * @phpstan-type ReportFact array{label: string, value: string}
 * @phpstan-type ReportTable array{headings: non-empty-list<string>, rows: list<list<string>>}
 */
final class ReportSectionData extends Data
{
    /**
     * @param  list<string>  $paragraphs
     * @param  list<ReportFact>  $facts
     * @param  list<ReportChartData>  $charts
     * @param  list<ReportTable>  $tables
     */
    public function __construct(
        public string $title,
        public array $paragraphs = [],
        public array $facts = [],
        public array $charts = [],
        public array $tables = [],
    ) {
        foreach ($tables as $table) {
            foreach ($table['rows'] as $row) {
                throw_if(
                    \count($row) !== \count($table['headings']),
                    InvalidArgumentException::class,
                    "Every row of a table in the section \"{$title}\" must have one cell per heading.",
                );
            }
        }
    }
}
