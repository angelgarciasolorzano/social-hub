<?php

declare(strict_types=1);

namespace App\Modules\Admin\Enums;

/**
 * What the monitoring knows about a health check or scheduled task now. Only `Failing` and `Warning` open an
 * incident and only `Healthy` closes one; `Unknown` (too few runs in a row, old results, a task still running)
 * leaves everything as it is.
 */
enum MonitoringState: string
{
    case Failing = 'failing';

    case Warning = 'warning';

    case Healthy = 'healthy';

    case Unknown = 'unknown';
}
