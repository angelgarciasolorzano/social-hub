<?php

declare(strict_types=1);

namespace App\Modules\Admin\Enums;

use App\Support\Translation\TranslatedText;

/**
 * What a monitoring incident is about: a health check or a scheduled task. With its stored name, never the
 * translated one, it identifies the target of an incident, a silence or a severity.
 */
enum MonitoringTargetType: string
{
    case HealthCheck = 'health_check';

    case ScheduledTask = 'scheduled_task';

    public function label(): string
    {
        return TranslatedText::of('admin/monitoring.incidents.target_types.'.$this->value);
    }
}
