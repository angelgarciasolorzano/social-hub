<?php

declare(strict_types=1);

namespace App\Modules\Admin\Data;

use Spatie\LaravelData\Data;

/**
 * A whole report, with nothing about PDF or Word: both are written from this document, so both say the same. Every
 * text is ready to print, in the language of the report and as plain text: whoever writes the file escapes it.
 *
 * `period`, `generatedAt` and `generatedBy` are the full lines of the cover. `generatedBy` is null when the account
 * that asked for the report no longer exists.
 */
final class ReportDocumentData extends Data
{
    /**
     * @param  non-empty-list<ReportSectionData>  $sections
     */
    public function __construct(
        public string $title,
        public ?string $subtitle,
        public string $period,
        public string $generatedAt,
        public ?string $generatedBy,
        public array $sections,
    ) {}
}
