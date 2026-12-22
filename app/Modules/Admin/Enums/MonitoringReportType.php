<?php

declare(strict_types=1);

namespace App\Modules\Admin\Enums;

use App\Support\Translation\TranslatedText;

/**
 * What a monitoring report is about: the whole system, the incidents, or one scheduled task or health check.
 */
enum MonitoringReportType: string
{
    case System = 'system';

    case ScheduledTask = 'scheduled_task';

    case HealthCheck = 'health_check';

    case Incidents = 'incidents';

    public function label(): string
    {
        return TranslatedText::of('admin/reports.types.'.$this->value);
    }

    /**
     * What a report of this type includes, as the form to request one explains it.
     */
    public function description(): string
    {
        return TranslatedText::of('admin/reports.type_descriptions.'.$this->value);
    }

    /**
     * The days a report of this type can cover, shortest first. The run history of the tasks only keeps 30 days.
     *
     * @return non-empty-list<int>
     */
    public function periods(): array
    {
        return match ($this) {
            self::ScheduledTask => [7, 30],
            self::System, self::HealthCheck, self::Incidents => [7, 30, 90],
        };
    }

    /**
     * The kind of target the report needs, or null when it covers everything.
     */
    public function targetType(): ?MonitoringTargetType
    {
        return match ($this) {
            self::ScheduledTask => MonitoringTargetType::ScheduledTask,
            self::HealthCheck => MonitoringTargetType::HealthCheck,
            self::System, self::Incidents => null,
        };
    }
}
