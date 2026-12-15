<?php

declare(strict_types=1);

namespace App\Modules\Admin\Enums;

use App\Support\Translation\TranslatedText;

/**
 * How serious a monitoring incident is. It decides the channels of its notices
 * (`module.admin_monitoring.incidents.channels`).
 */
enum MonitoringSeverity: string
{
    case Critical = 'critical';

    case Warning = 'warning';

    public function label(): string
    {
        return TranslatedText::of('admin/monitoring.incidents.severities.'.$this->value);
    }

    /**
     * Whether this severity is more serious than the given one. Any severity is higher than none.
     */
    public function isHigherThan(?self $monitoringSeverity): bool
    {
        return $this->rank() > ($monitoringSeverity?->rank() ?? 0);
    }

    private function rank(): int
    {
        return match ($this) {
            self::Warning => 1,
            self::Critical => 2,
        };
    }
}
