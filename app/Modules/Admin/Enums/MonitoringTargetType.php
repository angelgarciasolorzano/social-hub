<?php

declare(strict_types=1);

namespace App\Modules\Admin\Enums;

use App\Modules\Admin\Filament\Pages\Health\HealthCheckResults;
use App\Modules\Admin\Filament\Pages\Health\Pages\ViewHealthCheck;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Pages\ViewScheduledTask;
use App\Modules\Admin\Filament\Pages\ScheduledTasks\Tables\ScheduledTasksTable;
use App\Support\Translation\TranslatedText;
use Spatie\ScheduleMonitor\Models\MonitoredScheduledTask;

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

    /**
     * The translated name of the check or task with the given stored name, or that name when it has none.
     */
    public function targetLabel(string $targetKey): string
    {
        return match ($this) {
            self::HealthCheck => HealthCheckResults::labelFor($targetKey, $targetKey),
            self::ScheduledTask => ScheduledTasksTable::taskLabel((new MonitoredScheduledTask)->forceFill(['name' => $targetKey])),
        };
    }

    /**
     * The panel page of the check or task with the given stored name, or null when it no longer exists.
     */
    public function detailUrl(string $targetKey): ?string
    {
        if ($this === self::HealthCheck) {
            return ViewHealthCheck::isRegisteredCheck($targetKey)
                ? ViewHealthCheck::getUrl(['check' => $targetKey], panel: 'admin')
                : null;
        }

        $monitoredScheduledTask = MonitoredScheduledTask::query()->where('name', $targetKey)->first();

        return $monitoredScheduledTask instanceof MonitoredScheduledTask
            ? ViewScheduledTask::getUrl(['task' => $monitoredScheduledTask->id], panel: 'admin')
            : null;
    }
}
