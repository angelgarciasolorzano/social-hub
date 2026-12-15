<?php

declare(strict_types=1);

namespace App\Modules\Admin\Enums;

use App\Support\Translation\TranslatedText;

/**
 * Where a monitoring incident stands: nobody took it yet, an administrator is reviewing it, or it is resolved, on
 * its own or by an administrator.
 */
enum MonitoringIncidentStatus: string
{
    case Open = 'open';

    case Acknowledged = 'acknowledged';

    case Resolved = 'resolved';

    public function label(): string
    {
        return TranslatedText::of('admin/monitoring.incidents.statuses.'.$this->value);
    }
}
