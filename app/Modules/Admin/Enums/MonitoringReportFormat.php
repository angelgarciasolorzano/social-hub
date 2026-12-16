<?php

declare(strict_types=1);

namespace App\Modules\Admin\Enums;

use App\Support\Translation\TranslatedText;

/**
 * The file format of a monitoring report. The value is also the extension of its file.
 */
enum MonitoringReportFormat: string
{
    case Pdf = 'pdf';

    case Docx = 'docx';

    public function label(): string
    {
        return TranslatedText::of('admin/monitoring.reports.formats.'.$this->value);
    }

    public function extension(): string
    {
        return $this->value;
    }

    public function mimeType(): string
    {
        return match ($this) {
            self::Pdf => 'application/pdf',
            self::Docx => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        };
    }
}
