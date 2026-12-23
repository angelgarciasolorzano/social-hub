<?php

declare(strict_types=1);

namespace App\Modules\Admin\Enums;

/**
 * What happened to a monitoring incident, one entry of its timeline each: what the monitoring did, what an
 * administrator did, each notice that was sent (`notified`, the notice in `message`) and each note (`note_added`).
 */
enum MonitoringIncidentEventType: string
{
    case Opened = 'opened';

    case Escalated = 'escalated';

    case Acknowledged = 'acknowledged';

    case Resolved = 'resolved';

    case Recovered = 'recovered';

    case TargetRemoved = 'target_removed';

    case Notified = 'notified';

    case NoteAdded = 'note_added';

    /**
     * Whether an administrator does it, instead of the monitoring on its own.
     */
    public function isDoneByAdministrator(): bool
    {
        return \in_array($this, [self::Acknowledged, self::Resolved, self::NoteAdded], true);
    }
}
