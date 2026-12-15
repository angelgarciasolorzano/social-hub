<?php

declare(strict_types=1);

namespace App\Modules\Admin\Enums;

/**
 * What happened to a monitoring incident, one entry of its timeline each.
 */
enum MonitoringIncidentEventType: string
{
    case Opened = 'opened';

    case Escalated = 'escalated';

    case Acknowledged = 'acknowledged';

    case Resolved = 'resolved';

    case Recovered = 'recovered';

    case TargetRemoved = 'target_removed';

    /**
     * Whether an administrator does it, instead of the monitoring on its own.
     */
    public function isDoneByAdministrator(): bool
    {
        return $this === self::Acknowledged || $this === self::Resolved;
    }
}
