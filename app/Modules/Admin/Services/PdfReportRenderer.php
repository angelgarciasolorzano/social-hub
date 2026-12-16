<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Data\ReportDocumentData;
use Spatie\LaravelPdf\Enums\Format;
use Spatie\LaravelPdf\Facades\Pdf;

/**
 * Writes a report as a PDF in A4, in the current language: the name of the application and the title above each
 * page, and the date and the page number below.
 */
final readonly class PdfReportRenderer
{
    private const int VERTICAL_MARGIN = 20;

    private const int HORIZONTAL_MARGIN = 15;

    public function __construct(private ReportChartGeometry $reportChartGeometry) {}

    /**
     * The content of the PDF, ready to be stored.
     */
    public function render(ReportDocumentData $reportDocumentData): string
    {
        return Pdf::view('admin::reports.document', [
            'document' => $reportDocumentData,
            'reportChartGeometry' => $this->reportChartGeometry,
        ])
            ->headerView('admin::reports.header', ['document' => $reportDocumentData])
            ->footerView('admin::reports.footer', ['document' => $reportDocumentData])
            ->format(Format::A4)
            ->margins(self::VERTICAL_MARGIN, self::HORIZONTAL_MARGIN, self::VERTICAL_MARGIN, self::HORIZONTAL_MARGIN)
            ->generatePdfContent();
    }
}
