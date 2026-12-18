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

    /**
     * How long to wait for the charts, in milliseconds. After it, the PDF is printed as it is. With the limits of
     * Chrome in `config/laravel-pdf.php` it adds up to less than the timeout of GenerateMonitoringReport.
     */
    private const int CHARTS_TIMEOUT = 5_000;

    /**
     * The content of the PDF, ready to be stored.
     */
    public function render(ReportDocumentData $reportDocumentData): string
    {
        return Pdf::view('admin::reports.document', ['document' => $reportDocumentData])
            ->headerView('admin::reports.header', ['document' => $reportDocumentData])
            ->footerView('admin::reports.footer', ['document' => $reportDocumentData])
            ->format(Format::A4)
            ->margins(self::VERTICAL_MARGIN, self::HORIZONTAL_MARGIN, self::VERTICAL_MARGIN, self::HORIZONTAL_MARGIN)
            ->waitUntilReady('window.reportChartsReady', self::CHARTS_TIMEOUT)
            ->generatePdfContent();
    }
}
