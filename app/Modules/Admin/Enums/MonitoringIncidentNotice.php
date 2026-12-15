<?php

declare(strict_types=1);

namespace App\Modules\Admin\Enums;

/**
 * The moments of an incident that are announced by mail and to Slack. Each value is its group of texts in
 * `admin/monitoring.incidents.notifications`.
 */
enum MonitoringIncidentNotice: string
{
    case Opened = 'opened';

    case Escalated = 'escalated';

    case Acknowledged = 'acknowledged';

    case Resolved = 'resolved';
}
