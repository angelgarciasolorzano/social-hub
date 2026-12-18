<?php

declare(strict_types=1);

namespace App\Modules\Admin\Enums;

use App\Support\Translation\TranslatedText;

/**
 * Where a monitoring report stands: waiting for the queue or being generated, ready to download, or failed.
 */
enum MonitoringReportStatus: string
{
    case Pending = 'pending';

    case Ready = 'ready';

    case Failed = 'failed';

    public function label(): string
    {
        return TranslatedText::of('admin/monitoring.reports.statuses.'.$this->value);
    }
}
