<?php

declare(strict_types=1);

namespace App\Modules\Admin\Enums;

use App\Support\Translation\TranslatedText;

/**
 * What a monitoring incident reports: a check or task that fails, or an anomaly, something that works but is much
 * slower or grows much faster than usual. A target can have one active incident of each kind.
 */
enum MonitoringIncidentKind: string
{
    case Failure = 'failure';

    case Anomaly = 'anomaly';

    public function label(): string
    {
        return TranslatedText::of('admin/monitoring.incidents.kinds.'.$this->value);
    }
}
